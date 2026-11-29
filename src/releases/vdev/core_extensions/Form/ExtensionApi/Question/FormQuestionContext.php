<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\Question;

/**
 * Contexte d'exécution d'un type de question.
 *
 * Il porte uniquement le nœud normalisé, le contenu validé de la version, le
 * mode du renderer, la locale et les données serveur explicitement autorisées.
 * Il ne contient ni modèle ORM, ni requête HTTP : un handler de type doit
 * rester utilisable en aperçu et en test.
 */
final readonly class FormQuestionContext
{
    /** Modes acceptés par le renderer public et l'administration. */
    public const MODES = ['create', 'edit', 'preview', 'readonly'];

    /**
     * @param array<string, mixed> $question Nœud de question normalisé.
     * @param array<string, mixed> $content Contenu de version normalisé.
     * @param list<array{value: string, label: string, disabled?: bool}> $options
     *        Options effectives résolues pour ce rendu ; une liste vide laisse
     *        le handler utiliser les options statiques de sa configuration.
     * @param array<string, mixed> $serverData Données serveur autorisées.
     */
    public function __construct(
        public array $question,
        public array $content,
        public string $mode,
        public string $locale,
        public array $options = [],
        public ?int $spaceId = null,
        public array $serverData = [],
    ) {
        if (!in_array($mode, self::MODES, true)) {
            throw new \InvalidArgumentException('Mode de renderer inconnu : ' . $mode);
        }

        if ($locale === '') {
            throw new \InvalidArgumentException('La locale du contexte est obligatoire.');
        }
    }

    /** Le mode autorise-t-il une saisie utilisateur ? */
    public function isEditable(): bool
    {
        return $this->mode === 'create' || $this->mode === 'edit';
    }

    /** Le mode est-il un aperçu sans soumission réelle ? */
    public function isPreview(): bool
    {
        return $this->mode === 'preview';
    }
}
