<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

/**
 * Lecture et écriture des réponses après autorisation du WF appelant.
 *
 * Le service ne vérifie aucune ACL, n’ouvre aucune transaction et ne pose
 * aucun verrou : l’hôte porte ces responsabilités.
 */
interface FormResponseService
{
    /**
     * @param array<string, mixed> $answers
     * @param array{owner_extension: string, owner_type: string, owner_id: string}|null $binding
     */
    public function createSubmitted(
        int $formId,
        int $versionId,
        array $answers,
        ?int $respondentUserId = null,
        ?string $submissionTokenHash = null,
        ?array $binding = null,
    ): int;

    public function consumeToken(string $tokenHash, int $spaceId, int $formId, int $versionId): bool;

    /** @param array{owner_extension: string, owner_type: string, owner_id: string} $binding */
    public function bind(int $responseId, array $binding): int;

    public function findById(int $responseId): ?FormResponseView;

    /** @return array<string, mixed> */
    public function readAnswers(int $responseId): array;

    /** @param array<string, mixed> $answers */
    public function updateAnswers(int $responseId, array $answers, ?int $actorId): void;
}
