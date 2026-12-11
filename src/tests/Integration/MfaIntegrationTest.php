<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\MfaMailHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Crypt\CryptHelper;
use YTassy\Tycms\CoreExts\Core\Helper\MfaHelper;
use YTassy\Tycms\CoreExts\Core\Mfa\Sms\SmsSender;
use YTassy\Tycms\CoreExts\Core\Mfa\Totp;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\WF\WFMfa;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Tests\Support\Integration\AuthenticationPages;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

final class MfaIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private AuthenticationPages $pages;
    private string $originalParams;
    private array $sessions = [];
    private int $userId;
    private string $email;
    private string $secret = '';
    private array $backupCodes = [];
    private \ArrayObject $smsMessages;
    private \ArrayObject $mailCodes;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);
        $db = $this->database->connection();
        $this->originalParams = $db->query('SELECT params FROM spaces WHERE id = 2')->fetch_assoc()['params'];
        $db->query("UPDATE spaces SET params = JSON_SET(params, '$.mfa_required', true, "
            . "'$.mfa_methods', JSON_ARRAY('totp'), '$.mfa_sso_exempt', false) WHERE id = 2");
        $this->smsMessages = new \ArrayObject();
        $this->mailCodes = new \ArrayObject();
        $this->pages = new AuthenticationPages($this->database);
        $this->pages->install(2, 'login');

        $this->email = 'mfa-' . bin2hex(random_bytes(6)) . '@integration.test';
        $password = password_hash('MotDePasseLong123', PASSWORD_DEFAULT);
        $statement = $db->prepare("INSERT INTO users (space_id, first_name, last_name, email, password, params) VALUES (2, 'Test', 'MFA', ?, ?, '{}')");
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
    public function requiredMfaForcesEnrollmentThenChallengesTheNextLogin(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);

        $login = $this->json($this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($login['mfa']);
        self::assertSame('/mfa', $login['url']);
        self::assertNull($this->sessionUser($session[0]));

        $page = $this->request($session, RequestMethod::GET, '/mfa');
        self::assertSame(200, $page->code);
        self::assertStringContainsString('core/mfa-challenge', $page->body);

        $start = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/start', [
            'method' => 'totp',
        ]));
        self::assertSame('totp', $start['method']);
        self::assertArrayHasKey('secret', $start);
        self::assertStringStartsWith('otpauth://totp/', $start['uri']);
        $this->secret = (string) $start['secret'];
        $sessionData = $this->sessionData($session[0]);
        self::assertTrue((bool) ($sessionData['mfa_enrollment']['pending'] ?? false), json_encode($sessionData));

        $code = Totp::code($this->secret, intdiv(time(), 30));
        $confirmed = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/confirm', [
            'method' => 'totp', 'code' => $code,
        ]));
        self::assertArrayHasKey('url', $confirmed, $confirmed['message'] ?? json_encode($confirmed));
        self::assertCount(10, $confirmed['backup_codes']);
        self::assertSame($this->userId, $this->sessionUser($session[0]));
        self::assertSame(1, $this->factorCount());

        // Deuxième connexion : le moyen est maintenant demandé.
        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $login = $this->json($this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($login['mfa']);
        self::assertNull($this->sessionUser($second[0]));

        $factorId = (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . ' LIMIT 1',
        )->fetch_assoc()['id'];
        $code = Totp::code($this->secret, intdiv(time(), 30));
        $verified = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'totp', 'factorId' => $factorId, 'code' => $code,
        ]));
        self::assertFalse($verified['mfa']);
        self::assertStringStartsWith('/fr/', (string) $verified['url']);
        self::assertSame($this->userId, $this->sessionUser($second[0]));
    }

    #[Test]
    public function reconnectReturnsToTheInitiatingPageWithAFreshReauthWindow(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $factorId = $this->enrollFirstFactor($session);
        $this->refreshCsrf($session);

        $logout = $this->json($this->request($session, RequestMethod::POST, '/account/api/reauth/logout', [
            'returnPath' => '/fr/mon-compte',
        ]));
        self::assertStringContainsString('reauth=', (string) $logout['url']);
        parse_str((string) parse_url((string) $logout['url'], PHP_URL_QUERY), $query);
        self::assertNotEmpty($query['reauth'] ?? null);

        $fresh = $this->session();
        $freshToken = $this->loginToken($fresh);
        $login = $this->json($this->request($fresh, RequestMethod::POST, '/auth/api/login', [
            'token' => $freshToken,
            'email' => $this->email,
            'password' => 'MotDePasseLong123',
            'reauth' => (string) $query['reauth'],
        ]));
        self::assertTrue($login['mfa']);
        self::assertNull($this->sessionUser($fresh[0]));

        $code = Totp::code($this->secret, intdiv(time(), 30));
        $verified = $this->json($this->request($fresh, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'totp', 'factorId' => $factorId, 'code' => $code,
        ]));
        self::assertFalse($verified['mfa']);
        self::assertSame('/fr/mon-compte', $verified['url']);
        $data = $this->sessionData($fresh[0]);
        self::assertArrayHasKey('mfa_reauth', $data);
        self::assertSame($this->userId, $data['mfa_reauth']['user_id']);
        self::assertGreaterThan(time(), (int) $data['mfa_reauth']['expires']);
    }

    #[Test]
    public function accountApiManagesSeveralFactorsAndRequiresReauth(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $firstFactor = $this->enrollFirstFactor($session);
        $this->refreshCsrf($session);

        $event = $this->database->connection()->query(
            "SELECT id, space_id, event_type, actor_id, subject_id FROM event_log "
                . "WHERE event_type = 'core.user.mfa.enabled' AND subject_id = " . $this->userId
                . ' ORDER BY id DESC LIMIT 1',
        )->fetch_assoc();
        self::assertNotNull($event, 'Événement core.user.mfa.enabled absent');
        self::assertSame(2, (int) $event['space_id']);

        $state = $this->json($this->request($session, RequestMethod::GET, '/account/api/mfa'));
        self::assertArrayHasKey('factors', $state, json_encode($state));
        self::assertCount(1, $state['factors']);
        self::assertSame(10, $state['backup_codes_remaining']);
        self::assertFalse($state['reauth']['recent']);

        // Sans réauthentification, l'ajout est refusé par le serveur.
        $refused = $this->json($this->request($session, RequestMethod::POST, '/account/api/mfa/start', [
            'method' => 'totp',
        ]));
        self::assertTrue($refused['is_message']);

        $code = Totp::code($this->secret, intdiv(time(), 30));
        $reauth = $this->json($this->request($session, RequestMethod::POST, '/account/api/reauth', [
            'method' => 'mfa', 'factorId' => $firstFactor, 'code' => $code,
        ]));
        self::assertFalse($reauth['is_message'], $reauth['message'] ?? json_encode($reauth));
        self::assertTrue($reauth['reauth']['recent']);

        $second = $this->json($this->request($session, RequestMethod::POST, '/account/api/mfa/start', [
            'method' => 'totp', 'label' => 'Deuxième appareil',
        ]));
        self::assertArrayHasKey('secret', $second);
        $secondCode = Totp::code((string) $second['secret'], intdiv(time(), 30));
        $afterSecond = $this->json($this->request($session, RequestMethod::POST, '/account/api/mfa/confirm', [
            'method' => 'totp', 'code' => $secondCode, 'label' => 'Deuxième appareil',
        ]));
        self::assertCount(2, $afterSecond['factors']);

        $secondFactorId = (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . " AND label = 'Deuxième appareil' LIMIT 1",
        )->fetch_assoc()['id'];
        $afterRemove = $this->json($this->request($session, RequestMethod::POST, '/account/api/mfa/remove', [
            'factorId' => $secondFactorId,
        ]));
        self::assertCount(1, $afterRemove['factors']);
        $disabled = $this->database->connection()->query(
            "SELECT id FROM event_log WHERE event_type = 'core.user.mfa.disabled' AND subject_id = " . $this->userId
                . ' ORDER BY id DESC LIMIT 1',
        )->fetch_assoc();
        self::assertNotNull($disabled, 'Événement core.user.mfa.disabled absent');

        $codes = $this->json($this->request($session, RequestMethod::POST, '/account/api/mfa/backup-codes'));
        self::assertCount(10, $codes['codes']);
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('SEC-094')]
    public function enrollmentIsRefusedInVerifyMode(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->enrollFirstFactor($session);

        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);

        // Session en mode verify : un appel direct à l'enrôlement doit être refusé.
        $refused = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/enroll/start', [
            'method' => 'totp',
        ]));
        self::assertTrue($refused['is_message']);
        self::assertSame(1, $this->factorCount());
        self::assertNull($this->sessionUser($second[0]));

        $confirm = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/enroll/confirm', [
            'method' => 'totp', 'code' => '000000',
        ]));
        self::assertTrue($confirm['is_message']);
        self::assertSame(1, $this->factorCount());
        self::assertNull($this->sessionUser($second[0]));
    }

    #[Test]
    public function realSmsSenderReadsTheStoredFactorTokenVersion(): void
    {
        $db = $this->database->connection();
        $row = $db->query("SELECT params FROM config WHERE extension = 'plg_core' AND space_id = 2")->fetch_assoc();
        $original = $row['params'] ?? '{}';
        $fresh = $this->session();
        $app = $this->application($fresh, RequestMethod::GET, '/');
        $crypto = $app->getOrAddSharedExtensionsClass(CryptHelper::class);

        $params = json_decode($original, true, flags: JSON_THROW_ON_ERROR);
        $params['mfa_sms_enabled'] = true;
        $params['mfa_sms_provider'] = 'smsfactor';
        $params['mfa_sms_sender'] = 'TyCMS';
        $params['mfa_sms_factor_token'] = $crypto->encrypt('token-test', 'mfa-sms-factor:v1');
        $params['mfa_sms_factor_token_key_version'] = 1;

        $json = json_encode($params, JSON_THROW_ON_ERROR);
        $statement = $db->prepare("UPDATE config SET params = ? WHERE extension = 'plg_core' AND space_id = 2");
        $statement->bind_param('s', $json);
        $statement->execute();

        try {
            $sender = new SmsSender($app);
            self::assertTrue($sender->available(2), 'Le jeton SMS Factor enregistré est illisible.');
        } finally {
            $statement = $db->prepare("UPDATE config SET params = ? WHERE extension = 'plg_core' AND space_id = 2");
            $statement->bind_param('s', $original);
            $statement->execute();
        }
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('SEC-098')]
    public function rateLimitLockSerializesTwoConnections(): void
    {
        $a = new TestDatabase($this->environment);
        $b = new TestDatabase($this->environment);
        $userId = $this->userId;

        $a->connection()->query('START TRANSACTION');
        $a->connection()->query('INSERT IGNORE INTO user_mfa_rate_locks (user_id) VALUES (' . $userId . ')');
        $a->connection()->query('SELECT user_id FROM user_mfa_rate_locks WHERE user_id = ' . $userId . ' FOR UPDATE');

        $b->connection()->query('SET SESSION innodb_lock_wait_timeout = 1');
        $b->connection()->query('START TRANSACTION');
        try {
            $b->connection()->query('INSERT IGNORE INTO user_mfa_rate_locks (user_id) VALUES (' . $userId . ')');
            self::fail('Le second verrou aurait dû attendre le premier.');
        } catch (\mysqli_sql_exception $error) {
            self::assertContains($error->getCode(), [1205, 1213], $error->getMessage());
        } finally {
            $a->connection()->query('COMMIT');
        }

        self::assertTrue((bool) $b->connection()->query(
            'INSERT IGNORE INTO user_mfa_rate_locks (user_id) VALUES (' . $userId . ')',
        ));
        $b->connection()->query('COMMIT');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('SEC-098')]
    public function lockingCountSeesEventsCommittedAfterTheSnapshot(): void
    {
        $a = new TestDatabase($this->environment);
        $b = new TestDatabase($this->environment);
        $userId = $this->userId;
        $where = "WHERE user_id = {$userId} AND kind = 'send' AND method = 'sms'";

        $a->connection()->query('START TRANSACTION');
        $a->connection()->query(
            "INSERT INTO user_mfa_rate_events (user_id, kind, method) VALUES ({$userId}, 'send', 'sms')",
        );
        $b->connection()->query('START TRANSACTION');
        $snapshotBefore = (int) $b->connection()->query(
            'SELECT COUNT(*) AS total FROM user_mfa_rate_events ' . $where,
        )->fetch_assoc()['total'];

        $a->connection()->query('COMMIT');
        try {
            $snapshotAfter = (int) $b->connection()->query(
                'SELECT COUNT(*) AS total FROM user_mfa_rate_events ' . $where,
            )->fetch_assoc()['total'];
            $lockedAfter = $b->connection()->query(
                'SELECT id FROM user_mfa_rate_events ' . $where . ' FOR UPDATE',
            )->num_rows;
            self::assertSame(0, $snapshotBefore);
            self::assertSame(0, $snapshotAfter, 'Le COUNT reste sur l’instantané REPEATABLE READ.');
            self::assertSame(1, $lockedAfter, 'La lecture FOR UPDATE voit l’événement validé.');
        } finally {
            $b->connection()->query('COMMIT');
        }
    }

    #[Test]
    public function adminResetClearsRateEventsAndLock(): void
    {
        $fresh = $this->session();
        $app = $this->application($fresh, RequestMethod::GET, '/');
        $helper = $app->getOrAddSharedExtensionsClass(MfaHelper::class);
        $helper->insertRateEvent($this->userId, 'failure', 'totp');
        $helper->lockRateLimit($this->userId);

        $wfMfa = $app->getOrAddSharedExtensionsClass(WFMfa::class);
        $wfMfa->resetForUser($this->userId);

        $db = $this->database->connection();
        self::assertSame(0, (int) $db->query(
            'SELECT COUNT(*) total FROM user_mfa_rate_events WHERE user_id = ' . $this->userId,
        )->fetch_assoc()['total']);
        self::assertSame(0, (int) $db->query(
            'SELECT COUNT(*) total FROM user_mfa_rate_locks WHERE user_id = ' . $this->userId,
        )->fetch_assoc()['total']);
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('SEC-097')]
    public function rateWindowsUseTheEventTimestamp(): void
    {
        $fresh = $this->session();
        $app = $this->application($fresh, RequestMethod::GET, '/');
        $helper = $app->getOrAddSharedExtensionsClass(MfaHelper::class);
        $db = $this->database->connection();

        $helper->insertRateEvent($this->userId, 'send', 'sms');
        $db->query("UPDATE user_mfa_rate_events SET created_at = DATE_SUB(current_timestamp(), INTERVAL 16 MINUTE) "
            . "WHERE user_id = " . $this->userId . " AND kind = 'send'");
        $helper->insertRateEvent($this->userId, 'send', 'sms');
        self::assertSame(1, $helper->sumRecentSends($this->userId, 900, 'sms'));

        $helper->insertRateEvent($this->userId, 'failure', 'totp');
        $db->query("UPDATE user_mfa_rate_events SET created_at = DATE_SUB(current_timestamp(), INTERVAL 16 MINUTE) "
            . "WHERE user_id = " . $this->userId . " AND kind = 'failure'");
        $helper->insertRateEvent($this->userId, 'failure', 'totp');
        self::assertSame(1, $helper->sumRecentAttempts($this->userId, 900));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('SEC-099')]
    public function enrollmentCannotCompleteWhileTheAccountIsLocked(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $login = $this->json($this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($login['mfa']);

        $start = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/start', [
            'method' => 'totp',
        ]));
        $secret = (string) $start['secret'];

        $app = $this->application($session, RequestMethod::GET, '/');
        $helper = $app->getOrAddSharedExtensionsClass(MfaHelper::class);
        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $helper->insertRateEvent($this->userId, 'failure', 'totp');
        }

        $confirm = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/confirm', [
            'method' => 'totp', 'code' => Totp::code($secret, intdiv(time(), 30)),
        ]));
        self::assertTrue($confirm['is_message']);
        self::assertSame(0, $this->factorCount());
        self::assertNull($this->sessionUser($session[0]));
    }

    #[Test]
    public function invalidMfaCodeDoesNotOpenTheSession(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);

        $factor = $this->enrollFirstFactor($session);
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);

        $failed = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'totp', 'factorId' => $factor, 'code' => '000000',
        ]));
        self::assertTrue($failed['is_message']);
        self::assertNull($this->sessionUser($session[0]));
    }

    #[Test]
    public function expiredChallengeRefusesTheCode(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->enrollFirstFactor($session);
        $factorId = (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . ' LIMIT 1',
        )->fetch_assoc()['id'];

        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        // Le challenge TOTP naît à la première tentative ; le rendre expiré ensuite.
        $this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'totp', 'factorId' => $factorId, 'code' => '000000',
        ]);
        $this->database->connection()->query(
            "UPDATE user_mfa_challenges SET expires_at = DATE_SUB(current_timestamp(), INTERVAL 1 MINUTE) "
                . "WHERE user_id = " . $this->userId . " AND context = 'login'",
        );
        $code = Totp::code($this->secret, intdiv(time(), 30));
        $expired = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'totp', 'factorId' => $factorId, 'code' => $code,
        ]));
        self::assertTrue($expired['is_message']);
        self::assertNull($this->sessionUser($second[0]));
    }

    #[Test]
    public function optionalMfaStillChallengesAnActiveFactor(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->enrollFirstFactor($session);
        $this->database->connection()->query(
            "UPDATE spaces SET params = JSON_SET(params, '$.mfa_required', false) WHERE id = 2",
        );

        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $login = $this->json($this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($login['mfa']);
        self::assertSame('/mfa', $login['url']);
        self::assertNull($this->sessionUser($second[0]));
    }

    #[Test]
    public function totpCodeCannotBeReplayedForANewSession(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->enrollFirstFactor($session);
        $factorId = (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . ' LIMIT 1',
        )->fetch_assoc()['id'];

        $code = Totp::code($this->secret, intdiv(time(), 30));
        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $verified = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'totp', 'factorId' => $factorId, 'code' => $code,
        ]));
        self::assertFalse($verified['mfa']);

        $third = $this->session();
        $thirdToken = $this->loginToken($third);
        $this->request($third, RequestMethod::POST, '/auth/api/login', [
            'token' => $thirdToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $replayed = $this->json($this->request($third, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'totp', 'factorId' => $factorId, 'code' => $code,
        ]));
        self::assertTrue($replayed['is_message']);
        self::assertNull($this->sessionUser($third[0]));
    }

    #[Test]
    public function ssoExemptionWaivesEnrollmentButStillHonoursAnActiveFactor(): void
    {
        // Un compte avec facteur : le SSO exempté demande quand même le moyen actif.
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->enrollFirstFactor($session);
        $this->database->connection()->query(
            "UPDATE spaces SET params = JSON_SET(params, '$.mfa_sso_exempt', true) WHERE id = 2",
        );

        $fresh = $this->session();
        $app = $this->application($fresh, RequestMethod::GET, '/');
        $space = $app->getOrAddSharedExtensionsClass(SpaceHelper::class)->getSpace(2);
        $wf = $app->getOrAddSharedExtensionsClass(WFMfa::class);
        $result = $wf->completePrimaryLogin($this->userId, 'sso', $space);
        self::assertTrue($result['mfa']);

        // Un autre compte sans facteur : l'activation n'est pas imposée.
        $otherEmail = 'sso-exempt-' . bin2hex(random_bytes(5)) . '@integration.test';
        $password = password_hash('MotDePasseLong123', PASSWORD_DEFAULT);
        $statement = $this->database->connection()->prepare(
            "INSERT INTO users (space_id, first_name, last_name, email, password, params) VALUES (2, 'Sso', 'Exempt', ?, ?, '{}')",
        );
        $statement->bind_param('ss', $otherEmail, $password);
        $statement->execute();
        $otherId = (int) $this->database->connection()->insert_id;

        try {
            $fresh = $this->session();
            $app = $this->application($fresh, RequestMethod::GET, '/');
            $space = $app->getOrAddSharedExtensionsClass(SpaceHelper::class)->getSpace(2);
            $wf = $app->getOrAddSharedExtensionsClass(WFMfa::class);
            $result = $wf->completePrimaryLogin($otherId, 'sso', $space);
            self::assertFalse($result['mfa']);
        } finally {
            $this->database->connection()->query('DELETE FROM users WHERE id = ' . $otherId);
        }
    }

    #[Test]
    public function backupCodeOpensTheSessionOnlyOnce(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->enrollFirstFactor($session);
        self::assertNotEmpty($this->backupCodes);

        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $verified = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'backup', 'code' => $this->backupCodes[0],
        ]));
        self::assertFalse($verified['mfa']);
        self::assertSame($this->userId, $this->sessionUser($second[0]));

        $third = $this->session();
        $thirdToken = $this->loginToken($third);
        $this->request($third, RequestMethod::POST, '/auth/api/login', [
            'token' => $thirdToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $reused = $this->json($this->request($third, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'backup', 'code' => $this->backupCodes[0],
        ]));
        self::assertTrue($reused['is_message']);
        self::assertNull($this->sessionUser($third[0]));
    }

    #[Test]
    public function smsMfaEnrollsAndVerifiesWithASentCode(): void
    {
        $this->setMfaMethods(['totp', 'sms']);
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);

        $start = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/start', [
            'method' => 'sms', 'phone' => '+33612345678', 'label' => 'Téléphone test',
        ]));
        self::assertSame('sms', $start['method']);
        self::assertNotEmpty($this->smsMessages);
        $code = $this->codeFromSms((string) $this->smsMessages[0]['message']);
        $confirmed = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/confirm', [
            'method' => 'sms', 'code' => $code, 'label' => 'Téléphone test',
        ]));
        self::assertArrayHasKey('url', $confirmed);
        self::assertSame($this->userId, $this->sessionUser($session[0]));

        $factorId = (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . " AND type = 'sms' LIMIT 1",
        )->fetch_assoc()['id'];
        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->request($second, RequestMethod::POST, '/auth/api/mfa/send', [
            'method' => 'sms', 'factorId' => $factorId,
        ]);
        $last = $this->smsMessages[count($this->smsMessages) - 1];
        $code = $this->codeFromSms((string) $last['message']);
        $verified = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'sms', 'factorId' => $factorId, 'code' => $code,
        ]));
        self::assertFalse($verified['mfa']);
        self::assertSame($this->userId, $this->sessionUser($second[0]));
    }

    #[Test]
    public function smsSendIsRateLimited(): void
    {
        $this->setMfaMethods(['sms']);
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/start', [
            'method' => 'sms', 'phone' => '+33612345678',
        ]);
        $code = $this->codeFromSms((string) $this->smsMessages[0]['message']);
        $this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/confirm', [
            'method' => 'sms', 'code' => $code,
        ]);
        $factorId = (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . " AND type = 'sms' LIMIT 1",
        )->fetch_assoc()['id'];

        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        // L'envoi d'enrôlement compte pour le plafond SMS de cinq sur la fenêtre.
        for ($index = 1; $index <= 4; $index++) {
            $send = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/send', [
                'method' => 'sms', 'factorId' => $factorId,
            ]));
            self::assertTrue($send['sent'] ?? false, 'envoi ' . $index . ' : ' . json_encode($send));
            $this->database->connection()->query(
                'UPDATE user_mfa_challenges SET last_sent = DATE_SUB(current_timestamp(), INTERVAL 61 SECOND) WHERE user_id = ' . $this->userId,
            );
        }
        $blocked = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/send', [
            'method' => 'sms', 'factorId' => $factorId,
        ]));
        self::assertTrue($blocked['is_message'], json_encode($blocked));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('SEC-095')]
    public function cancelPreservesFailedAttemptsForLockout(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $factorId = $this->enrollFirstFactor($session);

        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        for ($attempt = 1; $attempt <= 19; $attempt++) {
            $failed = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
                'method' => 'totp', 'factorId' => $factorId, 'code' => '000000',
            ]));
            self::assertTrue($failed['is_message'], 'tentative ' . $attempt);
        }
        $this->request($second, RequestMethod::POST, '/auth/api/mfa/cancel');

        // 19 échecs conservés, puis 10 autres dans un nouveau challenge.
        $third = $this->session();
        $thirdToken = $this->loginToken($third);
        $login = $this->json($this->request($third, RequestMethod::POST, '/auth/api/login', [
            'token' => $thirdToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($login['mfa']);
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $failed = $this->json($this->request($third, RequestMethod::POST, '/auth/api/mfa/verify', [
                'method' => 'totp', 'factorId' => $factorId, 'code' => '000000',
            ]));
            self::assertTrue($failed['is_message'], 'seconde série ' . $attempt);
        }
        $this->request($third, RequestMethod::POST, '/auth/api/mfa/cancel');

        // Le 30e échec est atteint après une nouvelle connexion.
        $fourth = $this->session();
        $fourthToken = $this->loginToken($fourth);
        $login = $this->json($this->request($fourth, RequestMethod::POST, '/auth/api/login', [
            'token' => $fourthToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($login['mfa']);
        $this->request($fourth, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'totp', 'factorId' => $factorId, 'code' => '000000',
        ]);

        $fifth = $this->session();
        $fifthToken = $this->loginToken($fifth);
        $locked = $this->json($this->request($fifth, RequestMethod::POST, '/auth/api/login', [
            'token' => $fifthToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($locked['is_message']);
        self::assertStringContainsString('Trop de tentatives', (string) $locked['message']);
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('SEC-095')]
    public function cancelPreservesSmsSendCounters(): void
    {
        $this->setMfaMethods(['sms']);
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/start', [
            'method' => 'sms', 'phone' => '+33612345678',
        ]);
        $code = $this->codeFromSms((string) $this->smsMessages[0]['message']);
        $this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/confirm', [
            'method' => 'sms', 'code' => $code,
        ]);
        $factorId = (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . " AND type = 'sms' LIMIT 1",
        )->fetch_assoc()['id'];

        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $firstSend = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/send', [
            'method' => 'sms', 'factorId' => $factorId,
        ]));
        self::assertTrue($firstSend['sent'] ?? false, json_encode($firstSend));
        $this->request($second, RequestMethod::POST, '/auth/api/mfa/cancel');

        // L'envoi d'enrôlement et celui d'avant annulation restent comptés.
        $third = $this->session();
        $thirdToken = $this->loginToken($third);
        $this->request($third, RequestMethod::POST, '/auth/api/login', [
            'token' => $thirdToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        // Le plafond SMS est de cinq : après l'enrôlement et l'envoi annulé, trois
        // envois sont encore autorisés, le quatrième est refusé.
        for ($index = 1; $index <= 3; $index++) {
            $send = $this->json($this->request($third, RequestMethod::POST, '/auth/api/mfa/send', [
                'method' => 'sms', 'factorId' => $factorId,
            ]));
            self::assertTrue($send['sent'] ?? false, 'envoi après annulation ' . $index . ' : ' . json_encode($send));
            $this->database->connection()->query(
                'UPDATE user_mfa_challenges SET last_sent = DATE_SUB(current_timestamp(), INTERVAL 61 SECOND) WHERE user_id = ' . $this->userId,
            );
        }
        $blocked = $this->json($this->request($third, RequestMethod::POST, '/auth/api/mfa/send', [
            'method' => 'sms', 'factorId' => $factorId,
        ]));
        self::assertTrue($blocked['is_message'], json_encode($blocked));
    }

    #[Test]
    public function emailMfaEnrollsAndVerifiesWithASentCode(): void
    {
        $this->setMfaMethods(['totp', 'email']);
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);

        $start = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/start', [
            'method' => 'email',
        ]));
        self::assertSame('email', $start['method']);
        self::assertNotEmpty($this->mailCodes);
        $code = (string) $this->mailCodes[0]['code'];
        $confirmed = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/confirm', [
            'method' => 'email', 'code' => $code,
        ]));
        self::assertArrayHasKey('url', $confirmed);
        self::assertSame(1, (int) $this->database->connection()->query(
            'SELECT email_verified FROM users WHERE id = ' . $this->userId,
        )->fetch_assoc()['email_verified']);

        $factorId = (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . " AND type = 'email' LIMIT 1",
        )->fetch_assoc()['id'];
        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $this->request($second, RequestMethod::POST, '/auth/api/mfa/send', [
            'method' => 'email', 'factorId' => $factorId,
        ]);
        $last = $this->mailCodes[count($this->mailCodes) - 1];
        $verified = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
            'method' => 'email', 'factorId' => $factorId, 'code' => (string) $last['code'],
        ]));
        self::assertFalse($verified['mfa']);
        self::assertSame($this->userId, $this->sessionUser($second[0]));
    }

    #[Test]
    public function methodDisabledForTheSpaceCannotBeEnrolled(): void
    {
        $this->setMfaMethods(['totp']);
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);

        $refused = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/start', [
            'method' => 'sms', 'phone' => '+33612345678',
        ]));
        self::assertTrue($refused['is_message']);
        self::assertSame(0, $this->factorCount());
    }

    private function codeFromSms(string $message): string
    {
        self::assertSame(1, preg_match('/\b([0-9]{6})\b/', $message, $matches), $message);
        return $matches[1];
    }

    #[Test]
    public function totpStepClaimIsAtomic(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $factorId = $this->enrollFirstFactor($session);

        $fresh = $this->session();
        $app = $this->application($fresh, RequestMethod::GET, '/');
        $helper = $app->getOrAddSharedExtensionsClass(MfaHelper::class);
        $step = intdiv(time(), 30) + 100;

        self::assertTrue($helper->claimTotpStep($factorId, $step));
        self::assertFalse($helper->claimTotpStep($factorId, $step));
        self::assertFalse($helper->claimTotpStep($factorId, $step - 1));
        self::assertTrue($helper->claimTotpStep($factorId, $step + 1));
    }

    #[Test]
    public function mfaIsLockedAfterThirtyFailedAttempts(): void
    {
        $session = $this->session();
        $token = $this->loginToken($session);
        $this->request($session, RequestMethod::POST, '/auth/api/login', [
            'token' => $token, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        $factor = $this->enrollFirstFactor($session);

        $second = $this->session();
        $secondToken = $this->loginToken($second);
        $this->request($second, RequestMethod::POST, '/auth/api/login', [
            'token' => $secondToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]);
        // Le challenge se ferme à 20 échecs ; les 10 suivants utilisent un nouveau challenge.
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $failed = $this->json($this->request($second, RequestMethod::POST, '/auth/api/mfa/verify', [
                'method' => 'totp', 'factorId' => $factor, 'code' => '000000',
            ]));
            self::assertTrue($failed['is_message'], 'tentative ' . $attempt);
        }

        $third = $this->session();
        $thirdToken = $this->loginToken($third);
        $login = $this->json($this->request($third, RequestMethod::POST, '/auth/api/login', [
            'token' => $thirdToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($login['mfa']);
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $failed = $this->json($this->request($third, RequestMethod::POST, '/auth/api/mfa/verify', [
                'method' => 'totp', 'factorId' => $factor, 'code' => '000000',
            ]));
            self::assertTrue($failed['is_message'], 'seconde série ' . $attempt);
        }

        $fourth = $this->session();
        $fourthToken = $this->loginToken($fourth);
        $locked = $this->json($this->request($fourth, RequestMethod::POST, '/auth/api/login', [
            'token' => $fourthToken, 'email' => $this->email, 'password' => 'MotDePasseLong123',
        ]));
        self::assertTrue($locked['is_message'], json_encode($locked));
        self::assertStringContainsString('Trop de tentatives', (string) $locked['message']);
        self::assertNull($this->sessionUser($fourth[0]));
    }

    /** @param array{0:string,1:string} $session */
    private function enrollFirstFactor(array &$session): int
    {
        $start = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/start', ['method' => 'totp']));
        $this->secret = (string) $start['secret'];
        $confirmed = $this->json($this->request($session, RequestMethod::POST, '/auth/api/mfa/enroll/confirm', [
            'method' => 'totp', 'code' => Totp::code($this->secret, intdiv(time(), 30)),
        ]));
        $this->backupCodes = $confirmed['backup_codes'] ?? [];

        return (int) $this->database->connection()->query(
            'SELECT id FROM user_mfa_factors WHERE user_id = ' . $this->userId . ' LIMIT 1',
        )->fetch_assoc()['id'];
    }

    /** @param array{0:string,1:string} $session */
    private function refreshCsrf(array &$session): void
    {
        $app = $this->application($session, RequestMethod::GET, '/');
        $session[1] = $app->getSession()->getCsrfToken();
        $session[0] = $this->sessionKey($app);
        $this->sessions[] = $session[0];
    }

    /** @param array{0:string,1:string} $session */
    private function loginToken(array $session): string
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
        $request = new Request(
            method: $method,
            uri: $uri,
            body: $method === RequestMethod::POST ? $body : [],
            headers: $method === RequestMethod::POST ? ['X-CSRF-Token' => $session[1]] : [],
            cookies: ['session_key' => $session[0]],
            host: TestFixtures::SITE_HOST,
        );
        $app = new Application($this->environment->configuration());
        $app->initialiseOrThrow($request);
        $this->injectTransports($app);

        return $app;
    }

    private function injectTransports(Application $app): void
    {
        $smsMessages = $this->smsMessages;
        $sms = new class($app, $smsMessages) extends SmsSender {
            public function __construct(Application $app, private \ArrayObject $messages) { parent::__construct($app); }
            public function available(int $spaceId): bool { return true; }
            public function send(int $spaceId, string $recipient, string $message): bool
            {
                $this->messages[] = ['to' => $recipient, 'message' => $message];
                return true;
            }
        };
        $mailCodes = $this->mailCodes;
        $mail = new class($app, $mailCodes) extends MfaMailHelper {
            public function __construct(Application $app, private \ArrayObject $codes) { parent::__construct($app); }
            public function enabledChannel(int $spaceId): ?array
            {
                return ['main_host' => 'localhost:8088', 'mail_from' => 'security@integration.test',
                    'mail_smtp_host' => 'security-smtp.test'];
            }
            public function emailMfaAvailable(int $spaceId): bool { return true; }
            public function sendMfaCode(int $spaceId, string $recipient, string $code, int $expiryMinutes, ?string $locale = null): bool
            {
                $this->codes[] = ['to' => $recipient, 'code' => $code];
                return true;
            }
            protected function sendHtmlWithParams(string|array $to, string $subject, string $html, array $params,
                string|array $cc = [], string|array $bcc = [], string|array $replyTo = [], array $attachments = [],
                array $logContext = []): bool { return true; }
        };
        $property = new \ReflectionProperty(Application::class, 'sharedExtensionsClasses');
        $shared = $property->getValue($app);
        $shared[SmsSender::class] = $sms;
        $shared[MfaMailHelper::class] = $mail;
        $property->setValue($app, $shared);
    }

    /** @param list<string> $methods */
    private function setMfaMethods(array $methods): void
    {
        $items = implode(',', array_map(
            static fn (string $method): string => "'" . preg_replace('/[^a-z]/', '', $method) . "'",
            $methods,
        ));
        $this->database->connection()->query(
            "UPDATE spaces SET params = JSON_SET(params, '$.mfa_methods', JSON_ARRAY($items)) WHERE id = 2",
        );
    }

    private function sessionKey(Application $app): string
    {
        return (string) (new \ReflectionProperty($app->getSession(), 'sessionKey'))->getValue($app->getSession());
    }

    /** @param array{0:string,1:string} $session */
    private function session(?int $userId = null): array
    {
        $key = bin2hex(random_bytes(24));
        $csrf = bin2hex(random_bytes(32));
        $data = serialize($userId === null
            ? ['current_space_id' => 2, 'csrf_token' => $csrf]
            : ['user_id' => $userId, 'current_space_id' => 2, 'csrf_token' => $csrf]);
        $statement = $this->database->connection()->prepare('INSERT INTO sessions (`key`, user_id, data) VALUES (?, ?, ?)');
        $statement->bind_param('sis', $key, $userId, $data);
        $statement->execute();
        $this->sessions[] = $key;

        return [$key, $csrf];
    }

    private function sessionData(string $key): array
    {
        $row = $this->database->connection()->query(
            "SELECT data FROM sessions WHERE `key` = '" . $this->database->connection()->real_escape_string($key) . "'",
        )->fetch_assoc();

        return $row === null ? [] : (array) unserialize($row['data'], ['allowed_classes' => false]);
    }

    private function sessionUser(string $key): ?int
    {
        $row = $this->database->connection()->query(
            "SELECT user_id FROM sessions WHERE `key` = '" . $this->database->connection()->real_escape_string($key) . "'",
        )->fetch_assoc();

        return $row === null || $row['user_id'] === null ? null : (int) $row['user_id'];
    }

    private function factorCount(): int
    {
        return (int) $this->database->connection()->query(
            'SELECT COUNT(*) n FROM user_mfa_factors WHERE user_id = ' . $this->userId,
        )->fetch_assoc()['n'];
    }

    private function json(Response $response): array
    {
        return json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
    }
}
