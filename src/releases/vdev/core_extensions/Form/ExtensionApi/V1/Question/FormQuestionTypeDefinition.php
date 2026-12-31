<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question;

/**
 * Définition enregistrée d'un type de question.
 *
 * Le propriétaire réel n'est pas fourni par l'appelant : le registre l'associe
 * au fournisseur en cours d'enregistrement, comme le registre des composants
 * de page. Les capacités décrites ici servent au validateur et à l'éditeur ;
 * les règles fines restent dans le handler.
 */
final readonly class FormQuestionTypeDefinition
{
    /**
     * @param FormNodeKind $nodeKind Kind du nœud portant ce type.
     * @param 'label'|'content'|null $contentKey Champ localisé portant le texte principal.
     * @param list<string> $localizedConfigPaths Chemins localisés de `config`, séparés par des points.
     * @param list<string> $localizedUiPaths Chemins localisés de `ui`, séparés par des points.
     * @param list<string> $validationKeys Clés admises dans `validation`.
     * @param list<string> $uiKeys Clés admises dans `ui`.
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $category,
        public string $handlerClass,
        public ?string $icon = null,
        public FormNodeKind $nodeKind = FormNodeKind::QUESTION,
        public ?string $contentKey = 'label',
        public FormContentFormat $contentFormat = FormContentFormat::PLAIN,
        public bool $hasAnswer = true,
        public int $maxOptions = 0,
        public bool $supportsEvaluation = false,
        public array $localizedConfigPaths = [],
        public array $localizedUiPaths = [],
        public array $validationKeys = [],
        public array $uiKeys = [],
    ) {
    }

    public function isStatic(): bool
    {
        return $this->nodeKind === FormNodeKind::STATIC;
    }

    public function isTechnical(): bool
    {
        return $this->nodeKind === FormNodeKind::TECHNICAL;
    }
}
