<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionTypeDefinition;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\IFormQuestionType;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\IFormQuestionTypeProvider;
use YTassy\Tycms\Exceptions\TechException;

/**
 * Registre explicite des types de question de `plg_form`.
 *
 * Il ne réutilise pas `FormFactory` : il associe chaque type à l'extension qui
 * l'a réellement déclaré, refuse les collisions et n'exécute aucune requête
 * métier pendant l'enregistrement. Un handler n'est instancié qu'à la première
 * utilisation.
 */
final class FormQuestionTypeRegistry extends BaseApplicationItem
{
    /** Un identifiant qualifié : au moins deux segments, minuscules et tirets. */
    private const TYPE_ID_PATTERN = '/\A[a-z][a-z0-9_-]*(\.[a-z][a-z0-9_-]*)+\z/';

    /** @var array<string, FormQuestionTypeDefinition> */
    private array $definitions = [];

    /** @var array<string, string> */
    private array $owners = [];

    /** @var array<string, IFormQuestionType> */
    private array $handlers = [];

    private ?string $registrationOwner = null;

    /**
     * Collecte les types d'un fournisseur en associant son identifiant réel.
     */
    public function registerProvider(string $ownerExtension, IFormQuestionTypeProvider $provider): void
    {
        if (preg_match('/\A(?:plg|mod|tpl)_[a-z][a-z0-9_]*\z/', $ownerExtension) !== 1) {
            throw new TechException('Identifiant de fournisseur invalide : ' . $ownerExtension);
        }

        $previous = $this->registrationOwner;
        $this->registrationOwner = $ownerExtension;

        try {
            $provider->formOnRegisterQuestionTypes($this);
        } finally {
            $this->registrationOwner = $previous;
        }
    }

    public function register(FormQuestionTypeDefinition $definition): void
    {
        // Un type hors d'un fournisseur viendrait du code appelant : on refuse
        // pour garantir un propriétaire réel et vérifiable.
        if ($this->registrationOwner === null) {
            throw new TechException('Un type de question doit être enregistré par un fournisseur.');
        }

        if (preg_match(self::TYPE_ID_PATTERN, $definition->id) !== 1) {
            throw new TechException('Identifiant de type de question invalide : ' . $definition->id);
        }

        if (array_key_exists($definition->id, $this->definitions)) {
            throw new TechException('Type de question déjà enregistré : ' . $definition->id);
        }

        if (!in_array($definition->nodeKind, [
            FormQuestionTypeDefinition::KIND_STATIC,
            FormQuestionTypeDefinition::KIND_QUESTION,
            FormQuestionTypeDefinition::KIND_TECHNICAL,
        ], true)) {
            throw new TechException('Kind invalide pour le type : ' . $definition->id);
        }

        // La classe doit exister, être concrète et implémenter le contrat.
        if (!class_exists($definition->handlerClass)) {
            throw new TechException('Handler de type de question introuvable : ' . $definition->id);
        }

        $reflection = new \ReflectionClass($definition->handlerClass);

        if (!$reflection->implementsInterface(IFormQuestionType::class) || !$reflection->isInstantiable()) {
            throw new TechException('Handler de type de question invalide : ' . $definition->id);
        }

        if ($definition->maxOptions < 0) {
            throw new TechException('Capacité d’options invalide pour le type : ' . $definition->id);
        }

        $this->definitions[$definition->id] = $definition;
        $this->owners[$definition->id] = $this->registrationOwner;
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->definitions);
    }

    public function find(string $id): ?FormQuestionTypeDefinition
    {
        return $this->definitions[$id] ?? null;
    }

    public function ownerOf(string $id): ?string
    {
        return $this->owners[$id] ?? null;
    }

    /** @return array<string, FormQuestionTypeDefinition> */
    public function all(): array
    {
        return $this->definitions;
    }

    /** @return list<FormQuestionTypeDefinition> */
    public function definitions(): array
    {
        return array_values($this->definitions);
    }

    public function handler(string $id): ?IFormQuestionType
    {
        $definition = $this->definitions[$id] ?? null;

        if ($definition === null) {
            return null;
        }

        return $this->handlers[$id] ??= new ($definition->handlerClass)($this);
    }
}
