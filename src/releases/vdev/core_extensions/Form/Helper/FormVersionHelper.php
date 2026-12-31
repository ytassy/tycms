<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Form\Models\FormVersion;

/**
 * Accès SQL aux versions d'un formulaire.
 *
 * Une version publiée est immuable : le helper n'expose d'écriture de contenu
 * que pour un brouillon. Les transitions de statut sont séparées pour que le
 * WF les ordonne dans sa transaction.
 */
final class FormVersionHelper extends BaseHelper
{
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    public function findById(int $id): ?FormVersion
    {
        return $this->db->selectOrmOneOrNull(
            FormVersion::class,
            'SELECT * FROM form_versions WHERE id = % LIMIT 1',
            [$id],
        );
    }

    public function findDraft(int $formId): ?FormVersion
    {
        return $this->db->selectOrmOneOrNull(
            FormVersion::class,
            "SELECT * FROM form_versions WHERE form_id = % AND status = 'draft' ORDER BY version_number DESC LIMIT 1",
            [$formId],
        );
    }

    public function findPublished(int $formId): ?FormVersion
    {
        return $this->db->selectOrmOneOrNull(
            FormVersion::class,
            "SELECT * FROM form_versions WHERE form_id = % AND status = 'published' ORDER BY version_number DESC LIMIT 1",
            [$formId],
        );
    }

    /** @return list<FormVersion> */
    public function listByFormId(int $formId): array
    {
        return $this->db->selectOrm(
            FormVersion::class,
            'SELECT * FROM form_versions WHERE form_id = % ORDER BY version_number DESC',
            [$formId],
        );
    }

    /** Numéro suivant ; le WF le calcule sous verrou de la définition. */
    public function nextVersionNumber(int $formId): int
    {
        $row = $this->db->selectOneOrNull(
            'SELECT COALESCE(MAX(version_number), 0) + 1 AS next_number FROM form_versions WHERE form_id = %',
            [$formId],
        );

        return $row === null ? 1 : (int) $row->next_number;
    }

    public function insert(FormVersion $version): int
    {
        $this->db->execute(
            'INSERT INTO form_versions
             (form_id, version_number, status, content, content_hash, schema_version,
              created_by, created, published_by, published_at)
             VALUES (%, %, %, %, %, %, %, %, %, %)',
            [
                $version->form_id,
                $version->version_number,
                $version->status,
                $version->content,
                $version->content_hash,
                $version->schema_version,
                $version->created_by,
                $version->created,
                $version->published_by,
                $version->published_at,
            ],
        );

        return $this->db->getLastInsertId();
    }

    /**
     * Enregistre le contenu d'un brouillon et son hash canonique.
     *
     * @param array<string, mixed> $content
     */
    public function saveDraftContent(
        int $versionId,
        array $content,
        string $contentHash,
        int $schemaVersion,
    ): void {
        $this->db->execute(
            "UPDATE form_versions
             SET content = %, content_hash = %, schema_version = %, updated = now()
             WHERE id = % AND status = 'draft'",
            [$this->encode($content), $contentHash, $schemaVersion, $versionId],
        );
    }

    public function archive(int $versionId): void
    {
        $this->db->execute(
            "UPDATE form_versions SET status = 'archived' WHERE id = % AND status = 'published'",
            [$versionId],
        );
    }

    public function publish(int $versionId, int $actorId): void
    {
        $this->db->execute(
            "UPDATE form_versions
             SET status = 'published', published_by = %, published_at = now()
             WHERE id = % AND status = 'draft'",
            [$actorId, $versionId],
        );
    }

    /** @param array<string, mixed> $content */
    public function encode(array $content): string
    {
        return json_encode($content, self::JSON_FLAGS);
    }

    /** @return array<string, mixed> */
    public function decode(string $content): array
    {
        $decoded = json_decode($content, true);

        return is_array($decoded) ? $decoded : [];
    }
}
