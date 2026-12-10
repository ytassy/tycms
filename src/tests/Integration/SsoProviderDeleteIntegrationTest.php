<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Suppression d'un fournisseur SSO.
 *
 * Le lien d'un compte bloque la suppression : le compte peut n'avoir aucun
 * autre moyen de se connecter. Une suppression acceptée nettoie les jetons
 * d'intégration et les sélections sso_provider_ids des espaces.
 */
final class SsoProviderDeleteIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private string $sessionKey;
    private string $csrfToken;
    private int $providerId;
    private string $originalParams;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);

        $connection = $this->database->connection();
        $this->originalParams = (string) $connection->query(
            'SELECT params FROM spaces WHERE id = ' . TestFixtures::SITE_SPACE_ID
        )->fetch_assoc()['params'];

        $connection->query('INSERT INTO sso_providers (space_id, name, enabled, protocol, config, mapping, '
            . 'login_button_text, register_button_text) VALUES ('
            . TestFixtures::SITE_SPACE_ID . ", 'Fournisseur de test', 1, 'oidc', '{}', '{}', '', '')");
        $this->providerId = (int) $connection->insert_id;

        $this->sessionKey = bin2hex(random_bytes(24));
        $this->csrfToken = bin2hex(random_bytes(32));
        $data = serialize([
            'user_id' => 1,
            'current_space_id' => TestFixtures::SITE_SPACE_ID,
            'csrf_token' => $this->csrfToken,
        ]);
        $statement = $connection->prepare('INSERT INTO sessions (`key`, `user_id`, `data`) VALUES (?, 1, ?)');
        $statement->bind_param('ss', $this->sessionKey, $data);
        $statement->execute();
    }

    protected function tearDown(): void
    {
        $connection = $this->database->connection();
        $connection->query('DELETE FROM sso_links WHERE provider_id = ' . $this->providerId);
        $connection->query('DELETE FROM oauth_grants WHERE provider_id = ' . $this->providerId);
        $connection->query('DELETE FROM sso_providers WHERE id = ' . $this->providerId);
        $connection->query('DELETE FROM event_log WHERE event_type = \'core.sso.provider.deleted\' AND subject_id = ' . $this->providerId);

        $statement = $connection->prepare('UPDATE spaces SET params = ? WHERE id = ?');
        $spaceId = TestFixtures::SITE_SPACE_ID;
        $statement->bind_param('si', $this->originalParams, $spaceId);
        $statement->execute();

        $statement = $connection->prepare('DELETE FROM sessions WHERE `key` = ?');
        $statement->bind_param('s', $this->sessionKey);
        $statement->execute();
    }

    #[Test]
    public function deleteIsRefusedWhileAnAccountIsLinked(): void
    {
        $connection = $this->database->connection();
        $connection->query('INSERT INTO sso_links (user_id, provider_id, external_subject, data) VALUES (2, '
            . $this->providerId . ", 'subject-test', '')");

        $response = $this->api('delete', ['providerId' => (string) $this->providerId]);

        self::assertTrue($response['is_message'], 'La suppression doit être refusée par un message.');
        self::assertStringContainsString('1 compte', (string) $response['message']);
        self::assertSame(1, (int) $connection->query(
            'SELECT COUNT(*) AS total FROM sso_providers WHERE id = ' . $this->providerId
        )->fetch_assoc()['total'], 'Le fournisseur refusé reste en base.');
        self::assertSame(1, (int) $connection->query(
            'SELECT COUNT(*) AS total FROM sso_links WHERE provider_id = ' . $this->providerId
        )->fetch_assoc()['total'], 'La liaison du compte est conservée.');
    }

    #[Test]
    public function deleteCleansGrantsAndSpaceSelections(): void
    {
        $connection = $this->database->connection();
        $connection->query('INSERT INTO oauth_grants (user_id, provider_id, token_data) VALUES (2, '
            . $this->providerId . ", '')");
        $params = json_decode($this->originalParams, true);
        $params['sso_provider_ids'] = [$this->providerId, 999];
        $encoded = json_encode($params, JSON_THROW_ON_ERROR);
        $statement = $connection->prepare('UPDATE spaces SET params = ? WHERE id = ?');
        $spaceId = TestFixtures::SITE_SPACE_ID;
        $statement->bind_param('si', $encoded, $spaceId);
        $statement->execute();

        $response = $this->api('delete', ['providerId' => (string) $this->providerId]);

        self::assertFalse($response['error'] ?? false);
        self::assertTrue($response['deleted'] ?? false);
        self::assertSame(0, (int) $connection->query(
            'SELECT COUNT(*) AS total FROM sso_providers WHERE id = ' . $this->providerId
        )->fetch_assoc()['total']);
        self::assertSame(0, (int) $connection->query(
            'SELECT COUNT(*) AS total FROM oauth_grants WHERE provider_id = ' . $this->providerId
        )->fetch_assoc()['total'], 'Les jetons d’intégration sont effacés.');

        $stored = json_decode((string) $connection->query(
            'SELECT params FROM spaces WHERE id = ' . TestFixtures::SITE_SPACE_ID
        )->fetch_assoc()['params'], true);
        self::assertSame([999], $stored['sso_provider_ids'], 'Seul le fournisseur supprimé est retiré de la sélection.');

        self::assertSame(1, (int) $connection->query(
            'SELECT COUNT(*) AS total FROM event_log WHERE event_type = \'core.sso.provider.deleted\' AND subject_id = '
            . $this->providerId
        )->fetch_assoc()['total'], 'La suppression est journalisée.');
    }

    /** @param array<string,string> $body */
    private function api(string $path, array $body): array
    {
        $request = new Request(
            method: RequestMethod::POST,
            uri: '/administrator/api/sso-providers/' . $path,
            headers: ['X-CSRF-Token' => $this->csrfToken],
            cookies: ['session_key' => $this->sessionKey],
            body: $body,
            host: TestFixtures::SITE_HOST,
        );
        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);

        return json_decode($application->executeAndGetResponse()->body ?? '', true, 512, JSON_THROW_ON_ERROR);
    }
}
