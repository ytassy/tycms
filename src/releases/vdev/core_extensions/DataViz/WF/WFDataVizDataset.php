<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\WF;

use InvalidArgumentException;
use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;
use YTassy\Tycms\CoreExts\DataViz\Dataset\SqlDataset;
use YTassy\Tycms\CoreExts\DataViz\Permissions;
use YTassy\Tycms\CoreExts\DataViz\Query\DatasetSqlTemplate;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizHelpers;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Édition des datasets SQL et exécution de test.
 *
 * Le WF est la seule couche qui décide des ACL. Il contrôle le Space réel de
 * la session, la permission `plg_dataviz__SQL` et le jeton serveur. Le SQL
 * n’est jamais journalisé : seule une empreinte courte sert au diagnostic.
 */
final class WFDataVizDataset extends BaseWF
{
    use TraitCoreSharedHelpers;
    use TraitDataVizHelpers;

    private const MAX_TITLE_LENGTH = 255;
    private const MAX_DESCRIPTION_LENGTH = 2000;
    private const MAX_SQL_LENGTH = 20000;
    private const MAX_ROWS = 5000;
    private const TEST_ROW_LIMIT = 50;

    /** @return array<string, mixed> */
    public function getEditorDirectory(): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertView($spaceId);

        $canEdit = $this->coreAclHelper->hasGlobalPermission(Permissions::EDIT, $spaceId);
        $canSql = $this->coreAclHelper->hasGlobalPermission(Permissions::SQL, $spaceId);

        $datasets = $this->datavizEngine->catalog($spaceId, false);

        if ($canSql) {
            foreach ($this->datavizSqlDatasetRepository->listForSpace($spaceId) as $dataset) {
                $datasets[] = $this->presentSqlDataset($dataset);
            }
        }

        $space = $this->coreSpaceHelper->getCurrentSpace();

        return [
            'space' => ['id' => $spaceId, 'title' => (string) $space->title],
            'can_edit' => $canEdit,
            'can_sql' => $canSql,
            'sql_token_configured' => $this->datavizSqlAccessToken->isConfigured(),
            'sql_unlocked' => $this->datavizSqlAccessToken->isUnlocked(),
            'datasets' => $datasets,
        ];
    }

    /** @return array<string, mixed> */
    public function createSqlDataset(object $data, ?string $token): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertSqlAuthor($spaceId);
        $this->assertToken($spaceId, $token);

        $payload = $this->normalizeDatasetPayload($data);
        $template = $this->validateTemplate($payload['sql'], $payload['parameters']);
        $rendered = $this->renderForIntrospection($template, $payload['parameters'], $spaceId);
        $columns = $this->describe($rendered);

        $this->db->execute(
            'INSERT INTO dataviz_datasets
                (space_id, title, description, sql_text, mode, columns_json, parameters_json, max_rows, created_by, created)
             VALUES (%, %, %, %, %, %, %, %, %, NOW())',
            [
                $spaceId,
                $payload['title'],
                $payload['description'],
                $payload['sql'],
                $payload['mode'],
                json_encode($columns, JSON_THROW_ON_ERROR),
                json_encode(array_map(
                    static fn (DatasetParameter $parameter): array => $parameter->toArray(),
                    $payload['parameters'],
                ), JSON_THROW_ON_ERROR),
                $payload['max_rows'],
                $this->currentUserId(),
            ],
        );

        $id = $this->db->getLastInsertId();

        $this->logInfo(
            'Dataset SQL créé.',
            [
                'dataset_id' => $id,
                'space_id' => $spaceId,
                'sql_hash' => substr(hash('sha256', $payload['sql']), 0, 16),
            ],
            'DATAVIZ_DATASET_CREATED',
            'dataviz',
        );

        return $this->getSqlDataset($id, $spaceId);
    }

    /** @return array<string, mixed> */
    public function updateSqlDataset(int $id, object $data, ?string $token): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertSqlAuthor($spaceId);
        $this->assertToken($spaceId, $token);
        $this->assertSqlDatasetExists($id, $spaceId);

        $payload = $this->normalizeDatasetPayload($data);
        $template = $this->validateTemplate($payload['sql'], $payload['parameters']);
        $rendered = $this->renderForIntrospection($template, $payload['parameters'], $spaceId);
        $columns = $this->describe($rendered);

        $this->db->execute(
            'UPDATE dataviz_datasets
                SET title = %, description = %, sql_text = %, mode = %, columns_json = %,
                    parameters_json = %, max_rows = %, updated_by = %, updated = NOW()
              WHERE id = % AND space_id = %',
            [
                $payload['title'],
                $payload['description'],
                $payload['sql'],
                $payload['mode'],
                json_encode($columns, JSON_THROW_ON_ERROR),
                json_encode(array_map(
                    static fn (DatasetParameter $parameter): array => $parameter->toArray(),
                    $payload['parameters'],
                ), JSON_THROW_ON_ERROR),
                $payload['max_rows'],
                $this->currentUserId(),
                $id,
                $spaceId,
            ],
        );

        $this->logInfo(
            'Dataset SQL modifié.',
            [
                'dataset_id' => $id,
                'space_id' => $spaceId,
                'sql_hash' => substr(hash('sha256', $payload['sql']), 0, 16),
            ],
            'DATAVIZ_DATASET_UPDATED',
            'dataviz',
        );

        return $this->getSqlDataset($id, $spaceId);
    }

    /** @return array{deleted: bool} */
    public function deleteSqlDataset(int $id, ?string $token): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertSqlAuthor($spaceId);
        $this->assertToken($spaceId, $token);
        $this->assertSqlDatasetExists($id, $spaceId);

        $this->db->execute(
            'DELETE FROM dataviz_datasets WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );

        $this->logInfo(
            'Dataset SQL supprimé.',
            ['dataset_id' => $id, 'space_id' => $spaceId],
            'DATAVIZ_DATASET_DELETED',
            'dataviz',
        );

        return ['deleted' => true];
    }

    /**
     * Exécute un brouillon de dataset sans l’enregistrer.
     *
     * @return array<string, mixed>
     */
    public function testSqlDataset(object $data, ?string $token): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertSqlAuthor($spaceId);
        $this->assertToken($spaceId, $token);

        $raw = $this->normalizeData($data);
        $sql = trim((string) ($raw['sql'] ?? ''));
        $parameters = $this->parseParameters($raw['parameters'] ?? []);
        $values = is_array($raw['values'] ?? null) ? $raw['values'] : [];

        $template = $this->validateTemplate($sql, $parameters);

        try {
            $rendered = $template->render(
                $values,
                $spaceId,
                fn (string|int|float|bool $value): string => $this->db->quote($value),
            );
        } catch (InvalidArgumentException $exception) {
            ExceptionResponse::throwWarning($exception->getMessage());
        }

        $columns = $this->describe($rendered);
        $result = $this->datavizReadOnlyQueryRunner->run($rendered, self::TEST_ROW_LIMIT);

        return [
            'columns' => $columns,
            'rows' => $result['rows'],
            'truncated' => $result['truncated'],
        ];
    }

    private function currentSpaceId(): int
    {
        return (int) $this->coreSpaceHelper->getCurrentSpace()->id;
    }

    private function assertView(int $spaceId): void
    {
        if (!$this->coreAclHelper->hasGlobalPermission(Permissions::VIEW, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour consulter Dataviz.');
        }
    }

    private function assertSqlAuthor(int $spaceId): void
    {
        if (!$this->coreAclHelper->hasGlobalPermission(Permissions::EDIT, $spaceId)
            || !$this->coreAclHelper->hasGlobalPermission(Permissions::SQL, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour modifier un dataset SQL.');
        }
    }

    private function assertToken(int $spaceId, ?string $token): void
    {
        if (!$this->datavizSqlAccessToken->isConfigured()) {
            ExceptionResponse::throwDanger(
                'L’éditeur SQL est désactivé : renseignez dataviz_sql_token dans configuration.php.',
            );
        }

        // Le premier jeton valide déverrouille la session pour une heure. Les
        // appels suivants n’ont plus besoin de le renvoyer.
        if ($this->datavizSqlAccessToken->isUnlocked()) {
            return;
        }

        if ($this->datavizSqlAccessToken->unlock($token)) {
            return;
        }

        // Le jeton lui-même n’est jamais journalisé.
        $this->logWarning(
            'Jeton de sécurité Dataviz refusé.',
            [
                'space_id' => $spaceId,
                'user_id' => $this->session->getUserId(),
            ],
            'DATAVIZ_SQL_TOKEN_REFUSED',
            'dataviz',
        );

        ExceptionResponse::throwDanger('Jeton de sécurité invalide.');
    }

    private function currentUserId(): int
    {
        $userId = $this->session->getUserId();

        if ($userId === null || $userId <= 0) {
            ExceptionResponse::throwDanger('Vous devez être connecté.');
        }

        return $userId;
    }

    /** @return array<string, mixed> */
    private function normalizeData(object $data): array
    {
        $decoded = json_decode(
            json_encode($data, JSON_THROW_ON_ERROR),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        if (!is_array($decoded)) {
            ExceptionResponse::throwWarning('Données invalides.');
        }

        return $decoded;
    }

    /**
     * @return array{title: string, description: string, sql: string, mode: string, max_rows: int, parameters: list<DatasetParameter>}
     */
    private function normalizeDatasetPayload(object $data): array
    {
        $raw = $this->normalizeData($data);

        $title = trim((string) ($raw['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            ExceptionResponse::throwWarning('Le titre est obligatoire et limité à 255 caractères.');
        }

        $description = trim((string) ($raw['description'] ?? ''));
        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            ExceptionResponse::throwWarning('La description est limitée à 2000 caractères.');
        }

        $sql = trim((string) ($raw['sql'] ?? ''));
        if ($sql === '' || strlen($sql) > self::MAX_SQL_LENGTH) {
            ExceptionResponse::throwWarning('La requête SQL est obligatoire et limitée à 20000 caractères.');
        }

        $mode = (string) ($raw['mode'] ?? 'detail');
        if (!in_array($mode, ['detail', 'aggregate'], true)) {
            ExceptionResponse::throwWarning('Mode de dataset inconnu.');
        }

        $maxRows = (int) ($raw['max_rows'] ?? 5000);
        if ($maxRows < 1 || $maxRows > self::MAX_ROWS) {
            ExceptionResponse::throwWarning('La limite de lignes doit être comprise entre 1 et 5000.');
        }

        $parameters = $this->parseParameters($raw['parameters'] ?? []);

        return [
            'title' => $title,
            'description' => $description,
            'sql' => $sql,
            'mode' => $mode,
            'max_rows' => $maxRows,
            'parameters' => $parameters,
        ];
    }

    /** @return list<DatasetParameter> */
    private function parseParameters(mixed $raw): array
    {
        if (!is_array($raw)) {
            ExceptionResponse::throwWarning('La liste des paramètres est invalide.');
        }

        $parameters = [];
        $names = [];

        foreach ($raw as $item) {
            if (!is_array($item)) {
                ExceptionResponse::throwWarning('Un paramètre est invalide.');
            }

            try {
                $parameter = DatasetParameter::fromArray($item);
            } catch (InvalidArgumentException $exception) {
                ExceptionResponse::throwWarning($exception->getMessage());
            }

            if (isset($names[$parameter->name])) {
                ExceptionResponse::throwWarning('Paramètre en double : ' . $parameter->name);
            }

            $names[$parameter->name] = true;
            $parameters[] = $parameter;
        }

        return $parameters;
    }

    /** @param list<DatasetParameter> $parameters */
    private function validateTemplate(string $sql, array $parameters): DatasetSqlTemplate
    {
        try {
            return new DatasetSqlTemplate($sql, $parameters);
        } catch (InvalidArgumentException $exception) {
            ExceptionResponse::throwWarning($exception->getMessage());
        }
    }

    /**
     * @param list<DatasetParameter> $parameters
     */
    private function renderForIntrospection(DatasetSqlTemplate $template, array $parameters, int $spaceId): string
    {
        $values = [];

        foreach ($parameters as $parameter) {
            $values[$parameter->name] = $this->sampleValue($parameter);
        }

        try {
            return $template->render(
                $values,
                $spaceId,
                fn (string|int|float|bool $value): string => $this->db->quote($value),
            );
        } catch (InvalidArgumentException $exception) {
            ExceptionResponse::throwWarning($exception->getMessage());
        }
    }

    private function sampleValue(DatasetParameter $parameter): mixed
    {
        return match ($parameter->type) {
            DatasetParameter::TYPE_NUMBER => 0,
            DatasetParameter::TYPE_BOOLEAN => false,
            DatasetParameter::TYPE_DATE => date('Y-m-d'),
            DatasetParameter::TYPE_DATETIME => date('Y-m-d H:i:s'),
            DatasetParameter::TYPE_SELECT => $parameter->choices[0]['value'] ?? 'exemple',
            DatasetParameter::TYPE_LIST => ['exemple'],
            default => 'exemple',
        };
    }

    /** @return list<array{name: string, type: string}> */
    private function describe(string $sql): array
    {
        try {
            return $this->datavizReadOnlyQueryRunner->describe($sql);
        } catch (Throwable $exception) {
            $this->logException($exception);
            ExceptionResponse::throwWarning('La requête SQL n’a pas pu être analysée : ' . $exception->getMessage());
        }
    }

    private function assertSqlDatasetExists(int $id, int $spaceId): void
    {
        if ($this->datavizSqlDatasetRepository->find($id, $spaceId) === null) {
            ExceptionResponse::throwWarning('Dataset SQL introuvable.');
        }
    }

    /** @return array<string, mixed> */
    private function getSqlDataset(int $id, int $spaceId): array
    {
        $dataset = $this->datavizSqlDatasetRepository->find($id, $spaceId);

        if ($dataset === null) {
            ExceptionResponse::throwWarning('Dataset SQL introuvable.');
        }

        return $this->presentSqlDataset($dataset);
    }

    /** @return array<string, mixed> */
    private function presentSqlDataset(SqlDataset $dataset): array
    {
        $required = [];

        try {
            $required = (new DatasetSqlTemplate($dataset->sql, $dataset->parameters))
                ->requiredParameterNames();
        } catch (InvalidArgumentException) {
            // Un dataset enregistré peut être devenu invalide après une règle
            // plus stricte : l’éditeur l’affiche encore et permet de le corriger.
        }

        return [
            'id' => 'sql:' . $dataset->id,
            'label' => $dataset->title,
            'description' => $dataset->description,
            'origin' => 'sql',
            'mode' => $dataset->mode,
            'max_rows' => $dataset->maxRows,
            'sql' => $dataset->sql,
            'columns' => array_map(static fn (array $column): array => [
                'name' => (string) ($column['name'] ?? ''),
                'label' => (string) ($column['label'] ?? $column['name'] ?? ''),
                'type' => (string) ($column['type'] ?? 'string'),
            ], $dataset->columns),
            'parameters' => array_map(
                static fn (DatasetParameter $parameter): array => $parameter->toArray() + [
                    'required' => in_array($parameter->name, $required, true),
                ],
                $dataset->parameters,
            ),
            'editable' => true,
        ];
    }
}
