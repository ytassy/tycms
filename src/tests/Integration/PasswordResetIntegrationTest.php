<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\EmailTemplateHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\PasswordResetMailHelper;
use YTassy\Tycms\CoreExts\Core\Helper\PasswordResetHelper;
use YTassy\Tycms\CoreExts\Core\Helper\UserHelper;
use YTassy\Tycms\CoreExts\Core\WF\Admin\WFExtensions;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

final class PasswordResetIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private array $originalParams = [];
    private array $originalCoreParams = [];
    private array $sessions = [];
    private array $messages = [];
    private int $userId;
    private int $groupId;
    private string $email;
    private ?int $providerId = null;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);

        foreach ([1, 2] as $id) {
            $this->originalParams[$id] = $this->database->connection()
                ->query('SELECT params FROM spaces WHERE id = ' . $id)->fetch_assoc()['params'];
            $this->configureSpace($id, ['main_host' => 'localhost:8088', 'sso_allow_reset_local_password' => false]);
            $this->originalCoreParams[$id] = $this->database->connection()
                ->query("SELECT params FROM config WHERE extension = 'plg_core' AND space_id = " . $id)
                ->fetch_assoc()['params'] ?? null;
            $this->configureRecoveryChannel($id, [
                'password_reset_mail_enabled' => true,
                'password_reset_mail_domain' => $id === 1 ? 'localhost:8088' : 'localhost:8089',
                'password_reset_mail_host' => $id === 1 ? 'root-smtp.test' : 'site-smtp.test',
                'password_reset_mail_from' => 'recovery@integration.test',
            ]);
        }

        // Un compte racine sans adhésion au Site permet de vérifier la récupération globale.
        $this->email = 'reset-' . bin2hex(random_bytes(6)) . '@integration.test';
        $statement = $this->database->connection()->prepare(
            "INSERT INTO users (space_id, email, password, params) VALUES (1, ?, 'old-hash', '{}')",
        );
        $statement->bind_param('s', $this->email);
        $statement->execute();
        $this->userId = (int) $this->database->connection()->insert_id;
        $db = $this->database->connection();
        $db->query("INSERT INTO user_groups (space_id, parent_id, type, name) VALUES (1, 2, 1, 'reset-" . $this->userId . "')");
        $this->groupId = (int) $db->insert_id;
        $db->query('INSERT INTO user_groups_map (user_id, group_id) VALUES (' . $this->userId . ', ' . $this->groupId . ')');
    }

    protected function tearDown(): void
    {
        $db = $this->database->connection();
        $db->query('DELETE FROM users WHERE id = ' . $this->userId);
        $db->query('DELETE FROM user_groups WHERE id = ' . $this->groupId);
        if ($this->providerId !== null) {
            $db->query('DELETE FROM sso_providers WHERE id = ' . $this->providerId);
        }
        foreach ($this->sessions as $key) {
            $statement = $db->prepare('DELETE FROM sessions WHERE `key` = ?');
            $statement->bind_param('s', $key);
            $statement->execute();
        }
        foreach ($this->originalParams as $id => $params) {
            $statement = $db->prepare('UPDATE spaces SET params = ? WHERE id = ?');
            $statement->bind_param('si', $params, $id);
            $statement->execute();
        }
        foreach ($this->originalCoreParams as $id => $params) {
            if ($params === null) {
                $statement = $db->prepare("DELETE FROM config WHERE extension = 'plg_core' AND space_id = ?");
                $statement->bind_param('i', $id);
            } else {
                $statement = $db->prepare("UPDATE config SET params = ? WHERE extension = 'plg_core' AND space_id = ?");
                $statement->bind_param('si', $params, $id);
            }
            $statement->execute();
        }
    }

    #[Group('SEC-018')]
    public function testRecoveryUsesOnlyTheChannelOfTheAccountsMainSpace(): void
    {
        $this->configureRecoveryChannel(1, ['password_reset_mail_enabled' => false]);
        $this->requestReset($this->session());
        self::assertCount(0, $this->messages);
        self::assertSame('', $this->user()['reset_password_token']);

        $this->configureRecoveryChannel(1, ['password_reset_mail_enabled' => true]);
        $this->requestReset($this->session());
        self::assertCount(1, $this->messages);
        $message = $this->messages[0];
        self::assertSame(1, $message['space_id']);
        self::assertSame('root-smtp.test', $message['smtp_host']);
        // Le contenu vient du modèle de Core, plus d'un objet du canal.
        self::assertSame('Réinitialiser votre mot de passe', $message['subject']);
        self::assertStringStartsWith('http://localhost:8088/reset-password/', $message['reset_url']);
        self::assertSame(PasswordResetHelper::hashToken($this->token()), $this->user()['reset_password_token']);
    }

    #[Group('SEC-018')]
    public function testRecoveryContentComesFromTheMainSpaceTemplate(): void
    {
        // La surcharge du modèle, réservée à ROOT, remplace l'ancien objet et
        // l'ancien message du canal ; les valeurs héritées du canal sont ignorées.
        $app = $this->application('/forgot-password', RequestMethod::GET, $this->session());
        $templates = $app->getOrAddSharedExtensionsClass(EmailTemplateHelper::class);
        $templates->save(1, 'plg_core__password_reset', 'fr', 'Sujet du Space principal',
            '<p>Votre lien : <a href="%reset_url%">Réinitialiser</a>.</p>', null);
        $this->configureRecoveryChannel(1, [
            'password_reset_mail_subject' => 'Objet du canal, ignoré',
            'password_reset_mail_body' => '<p>Message du canal, ignoré.</p>',
        ]);

        // Deux demandes successives : le délai par compte est désactivé ici.
        try {
            $this->requestReset($this->session(), configuration: ['password_reset_request_delay' => 0]);
            self::assertCount(1, $this->messages);
            self::assertSame('Sujet du Space principal', $this->messages[0]['subject']);
            self::assertStringContainsString('>Réinitialiser</a>', $this->messages[0]['body']);
            self::assertStringNotContainsString('ignoré', $this->messages[0]['body']);

            // Sans surcharge, le message de Core est repris tel quel.
            $templates->restore(1, 'plg_core__password_reset', 'fr');
            $this->requestReset($this->session(), configuration: ['password_reset_request_delay' => 0]);
            self::assertCount(2, $this->messages);
            self::assertSame('Réinitialiser votre mot de passe', $this->messages[1]['subject']);
        } finally {
            $templates->restore(1, 'plg_core__password_reset', 'fr');
        }
    }


    #[Group('SEC-018')]
    public function testRecoveryDoesNotAcceptLinksIssuedBeforeChannelProtection(): void
    {
        $token = $this->seedToken(0, legacy: true);
        $form = $this->request('/reset-password/' . $token, RequestMethod::GET, $this->session());
        self::assertStringNotContainsString('name="password"', $form->body);
    }

    #[Group('SEC-018')]
    public function testRootCanStoreAnAuthenticatedRecoveryChannelWithoutReturningItsSecret(): void
    {
        $app = $this->application('/administrator', RequestMethod::GET, $this->session(1));
        $db = $app->getDatabase();
        $db->execute('START TRANSACTION');
        try {
            $result = (new WFExtensions($app))->saveConfiguration(1, 'plg_core', (object) [
                'password_reset_mail_enabled' => true,
                'password_reset_mail_domain' => 'localhost:8088',
                'password_reset_mail_from' => 'recovery@integration.test',
                'password_reset_mail_host' => 'root-smtp.test',
                'password_reset_mail_auth' => true,
                'password_reset_mail_user' => 'recovery-test',
                'password_reset_mail_password' => 'mot-de-passe-smtp-factice',
            ]);
            self::assertArrayNotHasKey('password_reset_mail_password', $result['params']);
            self::assertArrayNotHasKey('password_reset_mail_key_version', $result['params']);

            $channel = (new PasswordResetMailHelper($app))->enabledChannel(1);
            self::assertNotNull($channel);
            self::assertSame(1, $channel['mail_smtp_pass_key_version']);
            self::assertStringStartsWith('tycmscrypt:v1:', $channel['mail_smtp_pass']);
        } finally {
            $db->execute('ROLLBACK');
        }
    }

    public function testRequestReplacementAndSingleUseRevokeOnlyTheTargetSessions(): void
    {
        $guest = $this->session();
        $page = $this->request('/forgot-password', RequestMethod::GET, $guest);
        self::assertSame(200, $page->code);
        self::assertStringContainsString('name="csrf_token"', $page->body);

        $this->requestReset($guest, csrf: 'invalid');
        self::assertSame('', $this->user()['reset_password_token']);
        self::assertCount(0, $this->messages);

        $this->requestReset($guest);
        $first = $this->token();
        self::assertSame(PasswordResetHelper::hashToken($first), $this->user()['reset_password_token']);
        self::assertStringStartsWith('http://localhost:8088/reset-password/', $this->messages[0]['reset_url']);

        // Le délai est commun aux navigateurs, sans modifier le lien pendant l'attente.
        $this->requestReset($this->session());
        self::assertCount(1, $this->messages);
        self::assertSame(PasswordResetHelper::hashToken($first), $this->user()['reset_password_token']);

        // Rendre le délai configurable permet un nouvel envoi immédiat dans ce scénario.
        $this->requestReset($guest, configuration: ['password_reset_request_delay' => 0]);
        $token = $this->token();
        self::assertNotSame($first, $token);
        self::assertStringNotContainsString('name="password"',
            $this->request('/reset-password/' . $first, RequestMethod::GET, $guest)->body);
        $form = $this->request('/reset-password/' . $token, RequestMethod::GET, $guest);
        self::assertSame('no-referrer', $form->httpHeaders['Referrer-Policy']);
        self::assertStringContainsString('name="password_confirmation"', $form->body);
        self::assertSame(PasswordResetHelper::hashToken($token), $this->user()['reset_password_token']);

        $this->save($guest, $token, confirmation: 'different');
        self::assertSame('old-hash', $this->user()['password']);
        $this->save($guest, $token, csrf: 'invalid');
        self::assertSame('old-hash', $this->user()['password']);

        $this->session($this->userId);
        $this->session($this->userId);
        $other = $this->session(1);
        $saved = $this->save($guest, $token);
        self::assertSame(303, $saved->code);
        $user = $this->user();
        self::assertTrue(password_verify('NouveauMotDePasse123', $user['password']));
        self::assertSame('', $user['reset_password_token']);
        self::assertSame(1, (int) $user['reset_count']);
        self::assertNotNull($user['reset_password_last_reset_date']);
        self::assertSame(0, (int) $this->database->connection()->query(
            'SELECT COUNT(*) AS n FROM sessions WHERE user_id = ' . $this->userId,
        )->fetch_assoc()['n']);
        self::assertSame(1, (int) $this->database->connection()->query(
            "SELECT COUNT(*) AS n FROM sessions WHERE `key` = '" . $other[0] . "'",
        )->fetch_assoc()['n']);
        $this->save($guest, $token);
        self::assertSame(1, (int) $this->user()['reset_count']);
    }

    public function testExpiryIsStrictAndUsesConfiguration(): void
    {
        $guest = $this->session();
        $token = $this->seedToken(1800);
        $this->save($guest, $token);
        self::assertSame('old-hash', $this->user()['password']);

        $this->save($guest, $token, configuration: ['password_reset_token_lifetime' => 3600]);
        self::assertSame(1, (int) $this->user()['reset_count']);

        $token = $this->seedToken(11);
        $this->save($guest, $token, configuration: ['password_reset_token_lifetime' => 10]);
        self::assertSame(1, (int) $this->user()['reset_count']);
    }

    public function testResetWhileLoggedInCreatesAGuestSession(): void
    {
        $token = $this->seedToken(0);
        $current = $this->session($this->userId);
        $this->save($current, $token);
        self::assertSame(1, (int) $this->user()['reset_count']);
        self::assertSame(0, (int) $this->database->connection()->query(
            'SELECT COUNT(*) AS n FROM sessions WHERE user_id = ' . $this->userId,
        )->fetch_assoc()['n']);
    }

    public function testSsoPolicyComesFromAccountOriginAndIsCheckedAgainOnSave(): void
    {
        $db = $this->database->connection();
        $db->query("INSERT INTO sso_providers (space_id, name, protocol, config, mapping, login_button_text, register_button_text) "
            . "VALUES (1, 'Reset test', 'oidc', '{}', '{}', '', '')");
        $this->providerId = (int) $db->insert_id;
        $db->query("INSERT INTO sso_links (user_id, provider_id, external_subject, data) VALUES ("
            . $this->userId . ', ' . $this->providerId . ", 'reset-test', 'unused')");
        $guest = $this->session();

        // Autoriser le Site ne doit pas contourner le refus de l'espace de création.
        $this->configureSpace(2, ['sso_allow_reset_local_password' => true]);
        $this->requestReset($guest);
        self::assertCount(0, $this->messages);

        $this->configureSpace(1, ['sso_allow_reset_local_password' => true]);
        $this->requestReset($guest);
        self::assertCount(1, $this->messages);
        $token = $this->token();
        $this->configureSpace(1, ['sso_allow_reset_local_password' => false]);
        $this->save($guest, $token);
        self::assertSame('old-hash', $this->user()['password']);
    }

    public function testUnknownBlockedAndSmtpFailureKeepTheSamePublicConfirmation(): void
    {
        $guest = $this->session();
        $this->requestReset($guest, email: 'unknown-reset@integration.test');
        $unknown = $this->request('/forgot-password', RequestMethod::GET, $guest)->body;
        $this->database->connection()->query('UPDATE users SET blocked = 1 WHERE id = ' . $this->userId);
        $this->requestReset($guest);
        $blocked = $this->request('/forgot-password', RequestMethod::GET, $guest)->body;
        self::assertSame($this->withoutCspNonce($unknown), $this->withoutCspNonce($blocked));
        self::assertCount(0, $this->messages);

        $this->database->connection()->query('UPDATE users SET blocked = 0 WHERE id = ' . $this->userId);
        $this->requestReset($guest, sent: false);
        self::assertSame('', $this->user()['reset_password_token']);
        self::assertSame(
            $this->withoutCspNonce($unknown),
            $this->withoutCspNonce($this->request('/forgot-password', RequestMethod::GET, $guest)->body),
        );
    }

    public function testPasswordChangedElsewhereInvalidatesTheLink(): void
    {
        $token = $this->seedToken(0);
        $guest = $this->session();
        $app = $this->application('/forgot-password', RequestMethod::GET, $guest);
        $app->getOrAddSharedExtensionsClass(UserHelper::class)->updatePassword($this->userId, 'AutreMotDePasse123');
        self::assertSame('', $this->user()['reset_password_token']);
        $this->save($guest, $token);
        self::assertTrue(password_verify('AutreMotDePasse123', $this->user()['password']));
    }

    public function testRecoveryRejectsTruncatedPasswordsWithoutConsumingTheToken(): void
    {
        $session = $this->session();
        $token = $this->seedToken(0);
        foreach ([str_repeat('a', 73), str_repeat('é', 37), "mot-de-passe\0invalide"] as $password) {
            $this->request('/reset-password/' . $token, RequestMethod::POST, $session, [
                'password' => $password, 'password_confirmation' => $password, 'csrf_token' => $session[1],
            ]);
            self::assertSame('old-hash', $this->user()['password']);
            self::assertSame(PasswordResetHelper::hashToken($token), $this->user()['reset_password_token']);
        }
    }

    public function testRecoveryLinkIsAccessibleWithoutASpaceOrBrowserSession(): void
    {
        $token = $this->seedToken(0);
        $response = $this->request('/reset-password/' . $token, RequestMethod::GET, ['', ''], host: 'ambiguous.integration.test');
        self::assertSame(200, $response->code);
        self::assertStringContainsString('name="password_confirmation"', $response->body);
    }

    /**
     * Le nonce CSP est tiré à chaque réponse : comparer la page publique sans
     * ce secret de rendu, qui ne change ni le contenu ni le comportement.
     */
    private function withoutCspNonce(string $html): string
    {
        return preg_replace('/nonce="[^"]*"/', 'nonce="[nonce]"', $html) ?? $html;
    }

    private function requestReset(array $session, ?string $email = null, ?string $csrf = null,
        array $configuration = [], bool $sent = true): Response
    {
        return $this->request('/forgot-password', RequestMethod::POST, $session,
            ['email' => $email ?? $this->email, 'csrf_token' => $csrf ?? $session[1]], $configuration, $sent);
    }

    private function save(array $session, string $token, ?string $confirmation = null,
        ?string $csrf = null, array $configuration = []): Response
    {
        return $this->request('/reset-password/' . $token, RequestMethod::POST, $session, [
            'password' => 'NouveauMotDePasse123',
            'password_confirmation' => $confirmation ?? 'NouveauMotDePasse123',
            'csrf_token' => $csrf ?? $session[1],
        ], $configuration);
    }

    private function request(string $uri, RequestMethod $method, array $session, array $body = [],
        array $configuration = [], bool $sent = true, string $host = TestFixtures::SITE_HOST): Response
    {
        $app = $this->application($uri, $method, $session, $body, $configuration, $host);
        // Remplacer uniquement le transport : routage, transactions et SQL sont réels.
        $record = function ($to, $subject, $html, $params, $logContext): void {
            self::assertSame('plg_core__password_reset', $logContext['template_key']);
            self::assertSame($this->email, $to);
            $this->messages[] = [
                'reset_url' => $logContext['secrets'][0],
                'space_id' => $logContext['space_id'],
                'smtp_host' => $params['mail_smtp_host'],
                'subject' => $subject,
                'body' => $html,
            ];
        };
        $mailer = new class($app, $record, $sent) extends PasswordResetMailHelper {
            public function __construct(Application $app, private \Closure $record, private bool $sent)
            {
                parent::__construct($app);
            }

            protected function sendHtmlWithParams(string|array $to, string $subject, string $html, array $params,
                string|array $cc = [],
                string|array $bcc = [], string|array $replyTo = [], array $attachments = [],
                array $logContext = []): bool
            {
                ($this->record)($to, $subject, $html, $params, $logContext);
                return $this->sent;
            }
        };
        $property = new ReflectionProperty(Application::class, 'sharedExtensionsClasses');
        $shared = $property->getValue($app);
        $shared[PasswordResetMailHelper::class] = $mailer;
        $property->setValue($app, $shared);

        $response = $app->executeAndGetResponse();
        $this->sessions[] = new ReflectionProperty($app->getSession(), 'sessionKey')->getValue($app->getSession());

        return $response;
    }

    private function application(string $uri, RequestMethod $method, array $session, array $body = [],
        array $configuration = [], string $host = TestFixtures::SITE_HOST): Application
    {
        $conf = $this->environment->configuration();
        $conf->mailonline = true; // Le transport de récupération est simulé dans request().
        foreach ($configuration as $key => $value) $conf->$key = $value;
        $app = new Application($conf);
        $app->initialiseOrThrow(new Request(method: $method, uri: $uri, body: $body,
            host: $host, cookies: ['session_key' => $session[0]]));

        return $app;
    }

    private function session(?int $userId = null): array
    {
        $key = bin2hex(random_bytes(24));
        $csrf = bin2hex(random_bytes(32));
        $data = serialize(['user_id' => $userId, 'current_space_id' => 2, 'csrf_token' => $csrf]);
        $statement = $this->database->connection()->prepare('INSERT INTO sessions (`key`, user_id, data) VALUES (?, ?, ?)');
        $statement->bind_param('sis', $key, $userId, $data);
        $statement->execute();
        $this->sessions[] = $key;

        return [$key, $csrf];
    }

    private function user(): array
    {
        return $this->database->connection()->query('SELECT * FROM users WHERE id = ' . $this->userId)->fetch_assoc();
    }

    private function token(): string
    {
        return basename(parse_url($this->messages[array_key_last($this->messages)]['reset_url'], PHP_URL_PATH));
    }

    private function seedToken(int $ageSeconds, bool $legacy = false): string
    {
        $token = bin2hex(random_bytes(32));
        $hash = $legacy ? hash('sha256', $token) : PasswordResetHelper::hashToken($token);
        $statement = $this->database->connection()->prepare('UPDATE users SET reset_password_token = ?, '
            . 'reset_password_request_date = DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ? SECOND) WHERE id = ?');
        $statement->bind_param('sii', $hash, $ageSeconds, $this->userId);
        $statement->execute();

        return $token;
    }

    private function configureSpace(int $id, array $changes): void
    {
        $current = $this->database->connection()->query('SELECT params FROM spaces WHERE id = ' . $id)->fetch_assoc()['params'];
        $params = json_encode(array_merge(json_decode($current, true, flags: JSON_THROW_ON_ERROR), $changes), JSON_THROW_ON_ERROR);
        $statement = $this->database->connection()->prepare('UPDATE spaces SET params = ? WHERE id = ?');
        $statement->bind_param('si', $params, $id);
        $statement->execute();
    }

    private function configureRecoveryChannel(int $spaceId, array $changes): void
    {
        $db = $this->database->connection();
        $select = $db->prepare("SELECT params FROM config WHERE space_id = ? AND extension = 'plg_core'");
        $select->bind_param('i', $spaceId);
        $select->execute();
        $current = $select->get_result()->fetch_assoc()['params'] ?? '{}';
        $params = json_encode(array_merge(json_decode($current, true, flags: JSON_THROW_ON_ERROR), $changes), JSON_THROW_ON_ERROR);
        $write = $db->prepare("INSERT INTO config (space_id, extension, params) VALUES (?, 'plg_core', ?)
            ON DUPLICATE KEY UPDATE params = VALUES(params)");
        $write->bind_param('is', $spaceId, $params);
        $write->execute();
    }
}
