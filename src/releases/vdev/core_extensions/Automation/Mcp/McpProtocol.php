<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Mcp;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationPrincipalType;
use YTassy\Tycms\CoreExts\Automation\Language\Limits;
use YTassy\Tycms\CoreExts\Automation\Traits\TraitAutomationHelpers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ServiceAccountTokenHelper;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Response\FileResponse;
use YTassy\Tycms\Response\Response;

/**
 * Protocole MCP sur transport Streamable HTTP.
 *
 * Authentification par jeton d'API d'un compte de service, JSON-RPC 2.0 sur un
 * endpoint POST unique, exécution de code via `McpCodeRunner`. Aucun jeton,
 * aucune source et aucun contenu utilisateur n'est journalisé.
 */
final class McpProtocol extends BaseHelper
{
    use TraitAutomationHelpers;

    /** Version MCP négociée par défaut. */
    public const PROTOCOL_VERSION = '2025-06-18';

    /** Versions acceptées en entrée, pour un client plus ancien. */
    private const SUPPORTED_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public const SERVER_NAME = 'tycms';
    public const SERVER_VERSION = '1.0.0';

    /** Plafond glissant : nombre d'appels acceptés par minute et par jeton. */
    public const MAX_REQUESTS_PER_MINUTE = 120;

    /** Nombre maximal d'actions demandées dans un appel get_actions. */
    private const MAX_ACTION_DETAILS = 20;

    /**
     * Résout le jeton d'API de la requête en contexte d'exécution.
     *
     * Le même contrôle sert l'endpoint JSON-RPC et les documents de
     * documentation : un client n'authentifie pas deux fois.
     *
     * @return array{user_id: int, space_id: int, token_id: int}|null
     */
    public function resolveToken(Request $request): ?array
    {
        $token = self::bearerToken($request);

        if ($token === null) {
            return null;
        }

        $tokenRow = $this->tokenHelper()->resolve($token);

        if ($tokenRow === null) {
            $this->logWarning('Jeton MCP refusé.', [], 'MCP_AUTH_FAILED', 'automation');

            return null;
        }

        $userId = (int) $tokenRow['user_id'];
        $spaceId = isset($tokenRow['space_id']) ? (int) $tokenRow['space_id'] : 0;
        $tokenId = (int) $tokenRow['id'];

        // Un jeton ne doit porter que sur un compte de service actif, rattaché
        // à un Space : tout autre cas est un refus générique.
        if ($spaceId <= 0 || !$this->isActiveServiceAccount($userId)) {
            $this->logWarning(
                'Jeton MCP rattaché à un compte ou un Space inutilisable.',
                ['user_id' => $userId],
                'MCP_SERVICE_ACCOUNT_INVALID',
                'automation',
            );

            return null;
        }

        return ['user_id' => $userId, 'space_id' => $spaceId, 'token_id' => $tokenId];
    }

    public function handle(Request $request): Response
    {
        $context = $this->resolveToken($request);

        if ($context === null) {
            return $this->unauthenticated(null);
        }

        $userId = $context['user_id'];
        $spaceId = $context['space_id'];
        $tokenId = $context['token_id'];

        $payload = json_decode($request->rawBody, true);

        if (!is_array($payload) || ($payload['jsonrpc'] ?? null) !== '2.0') {
            return McpJsonRpc::respond(McpJsonRpc::error(null, -32700, 'Requête JSON-RPC invalide.'), 400);
        }

        $id = $payload['id'] ?? null;
        $method = $payload['method'] ?? null;

        // Une notification se reconnaît à l'absence d'identifiant : le protocole
        // MCP envoie ainsi `notifications/initialized` juste après `initialize`.
        $isNotification = !array_key_exists('id', $payload);

        if (!is_string($method)) {
            return McpJsonRpc::respond(McpJsonRpc::error($id, -32600, 'Méthode absente.'), 400);
        }

        // Le plafond porte sur les exécutions de code. Il est vérifié avant le
        // dispatch pour éviter de démarrer un travail coûteux.
        if ($this->exceedsRateLimit($tokenId)) {
            $this->logWarning(
                'Plafond d’appels MCP atteint.',
                ['space_id' => $spaceId, 'token_id' => $tokenId],
                'MCP_RATE_LIMIT',
                'automation',
            );

            return McpJsonRpc::respond(McpJsonRpc::error($id, -32000, 'Trop de demandes.'), 429);
        }

        if ($isNotification) {
            return $this->handleNotification();
        }

        return McpJsonRpc::respond(
            $this->dispatch($id, $method, $payload['params'] ?? null, $userId, $spaceId, $tokenId),
        );
    }

    /**
     * Les notifications du protocole ne reçoivent aucun corps, quelle que soit
     * l'issue. Une méthode inconnue y est ignorée silencieusement.
     */
    private function handleNotification(): Response
    {
        return McpJsonRpc::accepted();
    }

    /**
     * @return array<string, mixed>
     */
    private function dispatch(
        mixed $id,
        string $method,
        mixed $params,
        int $userId,
        int $spaceId,
        int $tokenId,
    ): array {
        return match ($method) {
            'initialize' => McpJsonRpc::result($id, [
                'protocolVersion' => $this->negotiateVersion($params),
                'capabilities' => ['tools' => new \stdClass()],
                'serverInfo' => [
                    'name' => self::SERVER_NAME,
                    'version' => self::SERVER_VERSION,
                ],
                'instructions' => McpLanguageGuide::instructions($this->limits()),
            ]),
            'ping' => McpJsonRpc::result($id, new \stdClass()),
            'tools/list' => McpJsonRpc::result($id, ['tools' => $this->toolDefinitions()]),
            'tools/call' => $this->callTool($id, $params, $userId, $spaceId, $tokenId),
            default => McpJsonRpc::error($id, -32601, 'Méthode inconnue : ' . $method . '.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function callTool(mixed $id, mixed $params, int $userId, int $spaceId, int $tokenId): array
    {
        if (!is_array($params) || !is_string($params['name'] ?? null)) {
            return McpJsonRpc::error($id, -32602, 'Paramètres d’outil invalides.');
        }

        $name = $params['name'];
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $catalog = $this->toolCatalog($userId, $spaceId);

        return match ($name) {
            'tycms.run' => $this->runTool($id, $arguments, $userId, $spaceId, $tokenId),
            'tycms.list_actions' => McpJsonRpc::result($id, McpJsonRpc::toolContent([
                'actions' => $catalog->actions(),
            ])),
            'tycms.get_actions' => $this->getActionsTool($id, $arguments, $catalog),
            'tycms.list_context' => McpJsonRpc::result($id, McpJsonRpc::toolContent([
                'context' => $catalog->context(),
                'spaceId' => $spaceId,
            ])),
            'tycms.reference' => $this->referenceTool($id, $arguments, $catalog),
            'tycms.ping' => McpJsonRpc::result($id, McpJsonRpc::toolContent(['ok' => true])),
            default => McpJsonRpc::error($id, -32602, 'Outil inconnu : ' . $name . '.'),
        };
    }

    /**
     * Détail des actions demandées.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function getActionsTool(mixed $id, array $arguments, McpToolCatalog $catalog): array
    {
        $ids = $arguments['ids'] ?? null;

        if (!is_array($ids) || $ids === [] || !array_is_list($ids)) {
            return McpJsonRpc::error($id, -32602, 'Le paramètre « ids » doit être une liste non vide.');
        }

        if (count($ids) > self::MAX_ACTION_DETAILS) {
            return McpJsonRpc::error(
                $id,
                -32602,
                'Demandez au maximum ' . self::MAX_ACTION_DETAILS . ' actions par appel.',
            );
        }

        $validIds = [];

        foreach ($ids as $actionId) {
            if (!is_string($actionId) || trim($actionId) === '') {
                return McpJsonRpc::error($id, -32602, 'Chaque identifiant d’action doit être une chaîne non vide.');
            }

            $validIds[] = $actionId;
        }

        return McpJsonRpc::result($id, McpJsonRpc::toolContent($catalog->actionDetails($validIds)));
    }

    /**
     * Référence ou une seule section pour limiter la réponse.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function referenceTool(mixed $id, array $arguments, McpToolCatalog $catalog): array
    {
        $section = $arguments['section'] ?? null;

        if ($section !== null && !is_string($section)) {
            return McpJsonRpc::error($id, -32602, 'Le paramètre « section » doit être une chaîne.');
        }

        if ($section !== null && $section !== '' && $section !== 'all'
            && !in_array($section, McpToolCatalog::REFERENCE_SECTIONS, true)) {
            return McpJsonRpc::error($id, -32602, 'Section de référence inconnue.');
        }

        return McpJsonRpc::result($id, McpJsonRpc::toolContent($catalog->reference($section)));
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function runTool(mixed $id, array $arguments, int $userId, int $spaceId, int $tokenId): array
    {
        $source = $arguments['source'] ?? null;

        if (!is_string($source) || trim($source) === '') {
            return McpJsonRpc::error($id, -32602, 'Le paramètre « source » est requis.');
        }

        $input = $arguments['input'] ?? [];

        if (!is_array($input)) {
            return McpJsonRpc::error($id, -32602, 'Le paramètre « input » doit être un objet.');
        }

        try {
            $result = $this->mcpCodeRunner->runCode($source, $userId, $spaceId, $input, $tokenId);
        } catch (\Throwable $exception) {
            // La cause interne reste dans les journaux ; le client ne reçoit
            // jamais de détail de l'infrastructure.
            $this->logError(
                'Exécution MCP impossible.',
                ['space_id' => $spaceId, 'token_id' => $tokenId],
                'MCP_CODE_RUN_FAILED',
                'automation',
            );
            $this->logException($exception);

            return McpJsonRpc::error($id, -32603, 'L’exécution a échoué.');
        }

        // Un run en échec reste une réponse d'outil valide : `isError` signale
        // au client que la sortie n'est pas exploitable.
        return McpJsonRpc::result(
            $id,
            McpJsonRpc::toolContent($result, $result['status'] === 'failed'),
        );
    }

    /** @return list<array<string, mixed>> */
    private function toolDefinitions(): array
    {
        return [
            [
                'name' => 'tycms.run',
                'description' => 'Exécute un programme du langage TyCMS et retourne sa sortie. '
                    . 'Le programme contient une fonction main(). Les actions d’effet externe '
                    . '(envoi d’e-mails, notifications, messages Telegram/Slack/Discord, écritures '
                    . 'Google Sheets/Agenda) sont indisponibles.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'source' => ['type' => 'string', 'description' => 'Programme du langage TyCMS.'],
                        'input' => ['type' => 'object', 'description' => 'Charge utile exposée à $input.'],
                    ],
                    'required' => ['source'],
                ],
            ],
            [
                'name' => 'tycms.list_actions',
                'description' => 'Liste résumée des actions disponibles : identifiant, libellé, '
                    . 'description, effet, type de retour et droits. Appelez tycms.get_actions pour '
                    . 'le détail.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
            [
                'name' => 'tycms.get_actions',
                'description' => 'Renvoie le détail d’une ou plusieurs actions : paramètres, exemple '
                    . 'd’appel, schéma de retour et permissions. ' . self::MAX_ACTION_DETAILS
                    . ' actions au maximum par appel.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ids' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Identifiants des actions, par exemple core::getPage.',
                        ],
                    ],
                    'required' => ['ids'],
                ],
            ],
            [
                'name' => 'tycms.list_context',
                'description' => 'Décrit les variables de contexte et les limites du langage.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
            [
                'name' => 'tycms.reference',
                'description' => 'Documentation du langage, des fonctions et du modèle du site, ou '
                    . 'une section seule (architecture, language, syntax, domain, pageStyles, functions, context, extensions) '
                    . 'pour limiter la réponse. Le catalogue d’actions est fourni par tycms.list_actions '
                    . 'et tycms.get_actions.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'section' => [
                            'type' => 'string',
                            'description' => 'Section à renvoyer ; l’omettre ou mettre « all » pour tout.',
                            'enum' => McpToolCatalog::REFERENCE_SECTIONS,
                        ],
                    ],
                ],
            ],
            [
                'name' => 'tycms.ping',
                'description' => 'Vérifie la connexion au serveur MCP.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
        ];
    }

    /**
     * Le client annonce sa version ; le serveur répond la version commune la
     * plus récente, ou sa propre version si aucune ne correspond.
     */
    private function negotiateVersion(mixed $params): string
    {
        $requested = is_array($params) && is_string($params['protocolVersion'] ?? null)
            ? $params['protocolVersion']
            : null;

        if ($requested !== null && in_array($requested, self::SUPPORTED_VERSIONS, true)) {
            return $requested;
        }

        return self::PROTOCOL_VERSION;
    }

    private function actionRegistry(): ?\YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationActionRegistry
    {
        $plugin = $this->app->getExtensions()['plg_automation'] ?? null;

        return $plugin instanceof \YTassy\Tycms\CoreExts\Automation\Plugin
            ? $plugin->getActionRegistry()
            : null;
    }

    /**
     * Catalogue des actions pour le compte et le Space du jeton.
     *
     * Les champs allowed et missingPermissions épargnent un refus à l’appel.
     * Sans contexte, le catalogue reste la vue générique du registre. Dans tous
     * les cas, le dispatcher revérifie les permissions avant d’exécuter.
     */
    private function toolCatalog(?int $userId = null, ?int $spaceId = null): McpToolCatalog
    {
        $registry = $this->actionRegistry();
        $limits = $this->limits();
        $documentation = $this->mcpDocumentation();

        if ($userId === null || $spaceId === null) {
            return new McpToolCatalog($registry, null, $limits, $documentation);
        }

        $acl = $this->coreServices->acl();

        return new McpToolCatalog(
            $registry,
            static fn (string $permission): bool => $acl->userHasPermission($userId, $permission, $spaceId),
            $limits,
            $documentation,
        );
    }

    /** @return array<string, array<string, array{title: string, markdown: string}>> */
    private function mcpDocumentation(): array
    {
        $plugin = $this->app->getExtensions()['plg_automation'] ?? null;

        return $plugin instanceof \YTassy\Tycms\CoreExts\Automation\Plugin
            ? $plugin->getMcpDocumentation()
            : [];
    }

    private function limits(): Limits
    {
        return McpLimits::fromConfiguration($this->app->getConf());
    }

    private function tokenHelper(): ServiceAccountTokenHelper
    {
        /** @var ServiceAccountTokenHelper $helper */
        $helper = $this->getSharedExtensionsClass(ServiceAccountTokenHelper::class);

        return $helper;
    }

    private function isActiveServiceAccount(int $userId): bool
    {
        $row = $this->db->selectOneOrNull(
            'SELECT type, blocked FROM users WHERE id = % LIMIT 1',
            [$userId],
        );

        return $row !== null
            && ($row->type ?? '') === AutomationPrincipalType::SERVICE
            && (int) $row->blocked === 0;
    }

    /**
     * Plafond glissant : nombre d'appels acceptés par minute et par jeton.
     *
     * Le comptage s'appuie sur les exécutions enregistrées pour le jeton. Les
     * requêtes de lecture seule (`initialize`, `tools/list`, notifications) ne
     * produisent aucune exécution ; elles restent donc hors plafond. Ce point
     * faible est assumé : elles ne touchent ni contenu ni action, et un
     * plafond dédié demanderait une table de comptage.
     */
    private function exceedsRateLimit(int $tokenId): bool
    {
        $row = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM mcp_executions '
                . 'WHERE token_id = % AND created > DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND)',
            [$tokenId],
        );

        return $row !== null && (int) $row->total >= self::MAX_REQUESTS_PER_MINUTE;
    }

    private static function bearerToken(Request $request): ?string
    {
        $header = $request->header('Authorization', '');
        $header = is_string($header) ? trim($header) : '';

        if (preg_match('/\ABearer\s+(.+)\z/i', $header, $matches) !== 1) {
            return null;
        }

        // Un secret d'API fait 64 caractères hexadécimaux ; tout autre format
        // est rejeté avant de toucher la base.
        return preg_match('/\A[0-9a-f]{64}\z/', trim($matches[1])) === 1 ? trim($matches[1]) : null;
    }

    private function unauthenticated(mixed $id): Response
    {
        return McpJsonRpc::respond(
            McpJsonRpc::error($id, -32001, 'Authentification requise.'),
            401,
            ['WWW-Authenticate' => 'Bearer'],
        );
    }

    /**
     * Document Markdown du langage et de l'architecture.
     *
     * Servi par une route GET authentifiée par le même jeton : un humain ou un
     * agent peut lire le guide dans un navigateur sans passer par JSON-RPC.
     */
    public function guideDocument(): Response
    {
        return FileResponse::fromContent(
            McpLanguageGuide::markdown($this->limits()),
            'tycms-mcp-guide.md',
            'text/markdown; charset=UTF-8',
        );
    }

    /** Référence Markdown : guide, fonctions standard et modèle du site. */
    public function referenceDocument(?int $userId = null, ?int $spaceId = null): Response
    {
        $catalog = $this->toolCatalog($userId, $spaceId);

        return FileResponse::fromContent(
            McpReferenceMarkdown::render($catalog->reference(), $this->limits()),
            'tycms-mcp-reference.md',
            'text/markdown; charset=UTF-8',
        );
    }
}
