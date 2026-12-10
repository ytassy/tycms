<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Compte de service Google d'un Space, commun aux clients Sheets et Agenda.
 *
 * Le JSON est chiffré en base et n'est jamais journalisé. La configuration et
 * le client HTTP sont construits ici pour que les clients métier n'aient qu'à
 * demander leurs scopes.
 */
final class GoogleApiConfig extends BaseHelper
{
    private const HTTP_TIMEOUT_SECONDS = 15;
    private const CONNECT_TIMEOUT_SECONDS = 5;
    private const APPLICATION_NAME = 'TyCMS Automation';

    /** @var array<int, array<string, mixed>> */
    private array $configs = [];

    /**
     * Lit et déchiffre le compte de service du Space, une seule fois.
     *
     * @return array<string, mixed>
     */
    public function config(int $spaceId): array
    {
        if (isset($this->configs[$spaceId])) {
            return $this->configs[$spaceId];
        }

        // La configuration est stockée dans les paramètres de l'extension
        // Automatisation, un enregistrement par Space.
        $row = $this->db->selectOneOrNull(
            'SELECT params FROM config WHERE space_id = % AND extension = % LIMIT 1',
            [$spaceId, 'plg_automation'],
        );
        $params = [];

        if ($row !== null) {
            $decoded = json_decode((string) $row->params, true);
            $params = is_array($decoded) ? $decoded : [];
        }

        $encrypted = $params[GoogleServiceAccountConfig::FIELD] ?? '';

        if (!is_string($encrypted) || trim($encrypted) === '') {
            ExceptionResponse::throwWarning(
                'Aucune configuration Google n’est enregistrée pour cet espace.',
            );
        }

        // Une clé illisible ou invalide ne doit jamais fuiter dans les logs :
        // seul le Space est conservé dans le contexte.
        try {
            $json = $this->coreCryptHelper->decrypt(
                $encrypted,
                GoogleServiceAccountConfig::PURPOSE,
            );
            $config = GoogleServiceAccountConfig::validateJson($json);
        } catch (\Throwable $exception) {
            $this->logWarning(
                'La configuration Google est illisible.',
                ['space_id' => $spaceId],
                'GOOGLE_CONFIG_INVALID',
                'automation',
            );
            $this->logException($exception);

            ExceptionResponse::throwWarning('La configuration Google est invalide.');
        }

        return $this->configs[$spaceId] = $config;
    }

    /**
     * Client HTTP authentifié avec les seuls scopes demandés.
     *
     * @param list<string> $scopes
     */
    public function client(int $spaceId, array $scopes): \Google\Client
    {
        $client = new \Google\Client();
        $client->setApplicationName(self::APPLICATION_NAME);
        $client->setAuthConfig($this->config($spaceId));
        $client->setScopes($scopes);
        $client->setAccessType('offline');
        $client->setHttpClient(new \GuzzleHttp\Client([
            'timeout' => self::HTTP_TIMEOUT_SECONDS,
            'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
        ]));

        return $client;
    }
}
