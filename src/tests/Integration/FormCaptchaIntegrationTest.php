<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Captcha\PowCaptchaProvider;
use YTassy\Tycms\CoreExts\Core\Captcha\PowProof;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Challenge PoW réel sur la base d'intégration.
 *
 * Le test vérifie la table, la création, la consommation atomique et le refus
 * d'un contexte différent ou d'un rejeu.
 */
final class FormCaptchaIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private Application $application;
    /** @var array{0: string, 1: string} */
    private array $session;
    /** @var list<string> */
    private array $challengeIds = [];

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);

        // Les compteurs de création sont bornés : repartir d'une table vide
        // évite qu'un test précédent fasse échouer le suivant par limitation.
        $this->database->connection()->query('DELETE FROM core_pow_captcha_challenges');

        $this->session = $this->createSession(1);

        $request = new Request(
            method: RequestMethod::GET,
            uri: '/',
            body: [],
            headers: [],
            cookies: ['session_key' => $this->session[0]],
            host: TestFixtures::SITE_HOST,
        );

        $this->application = new Application($this->environment->configuration());
        $this->application->initialiseOrThrow($request);
    }

    protected function tearDown(): void
    {
        $db = $this->database->connection();

        foreach ($this->challengeIds as $id) {
            $statement = $db->prepare('DELETE FROM core_pow_captcha_challenges WHERE id = ?');
            $statement->bind_param('s', $id);
            $statement->execute();
        }

        $statement = $db->prepare('DELETE FROM sessions WHERE `key` = ?');
        $statement->bind_param('s', $this->session[0]);
        $statement->execute();
    }

    #[Test]
    public function aValidProofIsConsumedOnceAndCannotBeReplayed(): void
    {
        $provider = $this->provider();
        $context = ['form_id' => 12, 'version_id' => 34];

        $challenge = $provider->createChallenge('form-submission', $context);
        $this->challengeIds[] = $challenge->id;
        $nonce = $this->solve($challenge->challenge, $challenge->difficulty);

        // Le nonce décimal ne doit pas porter de zéro initial.
        $leadingZero = $provider->verifyAndConsume($challenge->id, '00', 'form-submission', $context);
        self::assertFalse($leadingZero->valid);
        self::assertSame('invalid_nonce', $leadingZero->errorCode);

        $first = $provider->verifyAndConsume($challenge->id, $nonce, 'form-submission', $context);
        self::assertTrue($first->valid, $first->errorCode);

        $replay = $provider->verifyAndConsume($challenge->id, $nonce, 'form-submission', $context);
        self::assertFalse($replay->valid);
        self::assertSame('captcha_replayed', $replay->errorCode);
    }

    #[Test]
    public function aWrongContextIsRefusedWithoutConsumingTheChallenge(): void
    {
        $provider = $this->provider();
        $context = ['form_id' => 12, 'version_id' => 34];

        $challenge = $provider->createChallenge('form-submission', $context);
        $this->challengeIds[] = $challenge->id;
        $nonce = $this->solve($challenge->challenge, $challenge->difficulty);

        $wrong = $provider->verifyAndConsume(
            $challenge->id,
            $nonce,
            'form-submission',
            ['form_id' => 12, 'version_id' => 35],
        );
        self::assertFalse($wrong->valid);
        self::assertSame('invalid_challenge', $wrong->errorCode);

        // La preuve reste utilisable avec le contexte d'origine.
        $valid = $provider->verifyAndConsume($challenge->id, $nonce, 'form-submission', $context);
        self::assertTrue($valid->valid, $valid->errorCode);
    }

    #[Test]
    public function difficultyComesFromTheCorePluginConfigurationForTheSpace(): void
    {
        $db = $this->database->connection();
        $previous = $db->query(
            "SELECT params FROM config WHERE space_id = 1 AND extension = 'plg_core' LIMIT 1"
        )->fetch_assoc();

        $db->query(
            "INSERT INTO config (space_id, extension, params) VALUES (1, 'plg_core', "
            . "'{\"captcha_pow_difficulty\":12}') "
            . "ON DUPLICATE KEY UPDATE params = VALUES(params)"
        );

        try {
            $challenge = $this->provider()->createChallenge('form-submission', ['form_id' => 12]);
            $this->challengeIds[] = $challenge->id;

            self::assertSame(12, $challenge->difficulty);
        } finally {
            if ($previous !== null && is_string($previous['params'] ?? null)) {
                $statement = $db->prepare(
                    "INSERT INTO config (space_id, extension, params) VALUES (1, 'plg_core', ?) "
                    . 'ON DUPLICATE KEY UPDATE params = VALUES(params)'
                );
                $statement->bind_param('s', $previous['params']);
                $statement->execute();
            } else {
                $db->query("DELETE FROM config WHERE space_id = 1 AND extension = 'plg_core'");
            }
        }
    }

    #[Test]
    public function theChallengeRouteCreatesAUsableChallenge(): void
    {
        $response = $this->api('/core/api/captcha/pow/challenge', [
            'purpose' => 'form-submission',
            'context' => json_encode(['form_id' => 12, 'version_id' => 34], JSON_THROW_ON_ERROR),
        ]);

        self::assertFalse($response['error'] ?? true, json_encode($response));
        self::assertIsString($response['id'] ?? null);
        self::assertIsString($response['challenge'] ?? null);
        self::assertIsInt($response['difficulty'] ?? null);
        $this->challengeIds[] = $response['id'];

        $nonce = $this->solve($response['challenge'], $response['difficulty']);
        $valid = $this->provider()->verifyAndConsume(
            $response['id'],
            $nonce,
            'form-submission',
            ['form_id' => 12, 'version_id' => 34],
        );

        self::assertTrue($valid->valid, $valid->errorCode);
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function api(string $uri, array $body): array
    {
        [$key, $csrf] = $this->session;

        $request = new Request(
            method: RequestMethod::POST,
            uri: $uri,
            body: $body,
            headers: ['X-CSRF-Token' => $csrf],
            cookies: ['session_key' => $key],
            host: TestFixtures::SITE_HOST,
        );

        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);

        return json_decode($application->executeAndGetResponse()->body ?? '', true, flags: JSON_THROW_ON_ERROR);
    }

    private function provider(): PowCaptchaProvider
    {
        $provider = $this->application->getOrAddSharedExtensionsClass(PowCaptchaProvider::class);
        self::assertInstanceOf(PowCaptchaProvider::class, $provider);

        return $provider;
    }

    private function solve(string $challenge, int $difficulty): string
    {
        for ($nonce = 0; ; $nonce++) {
            if (PowProof::hasLeadingZeroBits($challenge, (string) $nonce, $difficulty)) {
                return (string) $nonce;
            }
        }
    }

    /** @return array{0: string, 1: string} */
    private function createSession(int $userId): array
    {
        $key = bin2hex(random_bytes(24));
        $csrf = bin2hex(random_bytes(32));
        $data = serialize(['user_id' => $userId, 'current_space_id' => 2, 'csrf_token' => $csrf]);
        $statement = $this->database->connection()->prepare(
            'INSERT INTO sessions (`key`, `user_id`, `data`) VALUES (?, ?, ?)'
        );
        $statement->bind_param('sis', $key, $userId, $data);
        $statement->execute();

        return [$key, $csrf];
    }
}
