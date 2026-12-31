<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode;

/**
 * Contexte fiable d'une normalisation de réponses.
 *
 * Il porte le contenu validé, le mode, la locale et les options déjà préparées
 * côté serveur. Aucune valeur de ce contexte ne provient directement du
 * navigateur : l'hôte et le WF les construisent.
 */
final readonly class FormRuntimeContext
{
    /**
     * @param array<string, mixed> $content Contenu de version validé.
     * @param array<string, list<array{value: string, label: string, disabled?: bool}>> $optionsByQuestion
     *        Options effectives par identifiant de question ; le moteur les
     *        transmet au handler du type.
     * @param array<string, mixed> $serverData Données serveur explicitement autorisées.
     */
    public function __construct(
        public array $content,
        public FormRendererMode $mode,
        public string $locale,
        public array $optionsByQuestion = [],
        public ?int $spaceId = null,
        public ?int $userId = null,
        public array $serverData = [],
        public bool $allowDisabledOptions = false,
    ) {
        if ($locale === '') {
            throw new \InvalidArgumentException('La locale du contexte est obligatoire.');
        }
    }
}
