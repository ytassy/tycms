<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

/** Préparation publique d’une version de formulaire. */
interface FormPublicRuntime
{
    /** @param array<string, mixed> $content */
    public function assertAvailable(array $content): void;

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $existingAnswers
     * @param array<string, mixed> $preparationContext
     * @return array{content: array<string, mixed>, initial_answers: array<string, mixed>}
     */
    public function prepare(
        array $content,
        string $locale,
        int $spaceId,
        array $existingAnswers = [],
        array $preparationContext = [],
    ): array;

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function prepareRuntimeContent(
        array $content,
        string $locale,
        int $spaceId,
        array $context = [],
    ): array;
}
