<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\MfaMailHelper;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Tests\Support\Integration\AuthenticationPages;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

final class EmailValidationIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private AuthenticationPages $pages;
    private string $originalParams;
    private array $sessions = [];
    private int $userId;
    private string $email;
    private array $mails = [];

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);
        $db = $this->database->connection();
        $this->originalParams = $db->query('SELECT params FROM spaces WHERE id = 2')->fetch_assoc()['params'];
        $db->query("UPDATE spaces SET params = JSON_SET(params, '$.email_validation_enabled', true, "
            . "'$.mfa_required', false) WHERE id = 2");
        $this->pages = new AuthenticationPages($this->database);
        $this->pages->install(2, 'login');

        $this->email = 'verify-' . bin2hex(random_bytes(6)) . '@integration.test';
        $password = password_hash('MotDePasseLong123', PASSWORD_DEFAULT);
        $statement = $db->prepare("INSERT INTO users (space_id, first_name, last_name, email, email_verified, password, params) VALUES (2, 'Test', 'Mail', ?, 0, ?, '{}')");
        $statement->bind_param('ss', $this->email, $password);
        $statement->execute();
        $this->userId = (int) $db->insert_id;
    }

    protected function tearDown(): void
    {
        $this->pages->restore();
        $db = $this->database->connection();
        $statement = $db->prepare('UPDATE spaces SET params = ? WHERE id = 2');
        $statement->bind_param('s', $this->originalParams);
        $statement->execute();
        foreach ($this->sessions as $key) {
            $statement = $db->prepare('DELETE FROM sessions WHERE `key` = ?');
            $statement->bind_param('s', $key);
            $statement->execute();
        }
        $db->query('DELETE FROM users WHERE id = ' . $this->userId);
    }

    #[Test]
    public function unverifiedAccountCannotLoginUntilTheLinkIsConsumed(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);

        $login = $this->json($this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($login['email_verification']);
        self::assertNull($this->sessionUser($session[0]));
        self::assertNotEmpty($this->mails);

        $url = (string) $this->mails[0];
        self::assertStringContainsString('/verify-email/', $url);
        $verificationToken = substr($url, strrpos($url, '/') + 1);

        $page = $this->request($session, RequestMethod::GET, '/verify-email/' . $verificationToken);
        self::assertSame(200, $page->code);
        self::assertStringContainsString('Valider mon adresse', $page->body);

        $confirmed = $this->request($session, RequestMethod::POST, '/verify-email/' . $verificationToken, [
            'csrf_token' => $session[1],
        ]);
        self::assertSame(303, $confirmed->code);
        self::assertSame(1, (int) $this->database->connection()->query(
            'SELECT email_verified FROM users WHERE id = ' . $this->userId,
        )->fetch_assoc()['email_verified']);

        $secondToken = $this->loginToken($session);
        $login = $this->json($this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertFalse($login['mfa']);
        self::assertSame('/fr/', substr((string) $login['url'], 0, 4));
        self::assertSame($this->userId, $this->sessionUser($session[0]));
    }

    /** @param array{0:string,1:string} $session */
    private function loginToken(array &$session): string
    {
        $app = $this->application($session, RequestMethod::GET, '/login-fb');
        $token = $this->pages->token($app, 2, 'login');
        $session[0] = $this->sessionKey($app);
        $this->sessions[] = $session[0];

        return $token;
    }

    /** @param array{0:string,1:string} $session */
    private function request(array &$session, RequestMethod $method, string $uri, array $body = []): Response
    {
        $app = $this->application($session, $method, $uri, $body);
        $response = $app->executeAndGetResponse();
        $session[0] = $this->sessionKey($app);
        $this->sessions[] = $session[0];

        return $response;
    }

    /** @param array{0:string,1:string} $session */
    private function application(array &$session, RequestMethod $method, string $uri, array $body = []): Application
    {
        $conf = $this->environment->configuration();
        $conf->mailonline = true;
        $request = new Request(
            method: $method,
            uri: $uri,
            body: $method === RequestMethod::POST ? $body : [],
            headers: $method === RequestMethod::POST ? ['X-CSRF-Token' => $session[1]] : [],
            cookies: ['session_key' => $session[0]],
            host: TestFixtures::SITE_HOST,
        );
        $app = new Application($conf);
        $app->initialiseOrThrow($request);

        $mails = &$this->mails;
        $mailer = new class($app, $mails) extends MfaMailHelper {
            public function __construct(Application $app, private array &$mails)
            {
                parent::__construct($app);
            }

            public function enabledChannel(int $spaceId): ?array
            {
                return ['main_host' => 'localhost:8088', 'mail_from' => 'security@integration.test',
                    'mail_smtp_host' => 'security-smtp.test'];
            }

            protected function sendHtmlWithParams(string|array $to, string $subject, string $html, array $params,
                string|array $cc = [], string|array $bcc = [], string|array $replyTo = [], array $attachments = [],
                array $logContext = []): bool
            {
                $this->mails[] = (string) ($logContext['secrets'][0] ?? '');
                return true;
            }
        };
        $property = new \ReflectionProperty(Application::class, 'sharedExtensionsClasses');
        $shared = $property->getValue($app);
        $shared[MfaMailHelper::class] = $mailer;
        $property->setValue($app, $shared);

        return $app;
    }

    private function sessionKey(Application $app): string
    {
        return (string) (new \ReflectionProperty($app->getSession(), 'sessionKey'))->getValue($app->getSession());
    }

    /** @param array{0:string,1:string} $session */
    private function session(): array
    {
        $key = bin2hex(random_bytes(24));
        $csrf = bin2hex(random_bytes(32));
        $data = serialize(['current_space_id' => 2, 'csrf_token' => $csrf]);
        $statement = $this->database->connection()->prepare('INSERT INTO sessions (`key`, user_id, data) VALUES (?, ?, ?)');
        $userId = null;
        $statement->bind_param('sis', $key, $userId, $data);
        $statement->execute();
        $this->sessions[] = $key;

        return [$key, $csrf];
    }

    private function sessionUser(string $key): ?int
    {
        $row = $this->database->connection()->query(
            "SELECT user_id FROM sessions WHERE `key` = '" . $this->database->connection()->real_escape_string($key) . "'",
        )->fetch_assoc();

        return $row === null || $row['user_id'] === null ? null : (int) $row['user_id'];
    }

    private function json(Response $response): array
    {
        return json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
    }
}
