<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\Question;

/**
 * Contrat d'un type de question natif ou fourni par une extension.
 *
 * `normalizeConfig` refuse une configuration invalide par une
 * `FormQuestionTypeException` ; `normalizeAnswer` convertit une valeur reçue
 * vers la forme persistée ; `validateAnswer` retourne des codes stables après
 * normalisation. Aucune de ces méthodes ne lit la requête HTTP ni ne décide
 * d'une ACL.
 */
interface IFormQuestionType
{
    /** Configuration vide ou valeurs par défaut d'un nouveau nœud. */
    public function getDefaultConfig(): array;

    /** Valeur initiale d'une question sans défaut déclaré. */
    public function getDefaultAnswer(array $question): mixed;

    /**
     * Valide et normalise la configuration du nœud.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     *
     * @throws FormQuestionTypeException quand la configuration est invalide
     */
    public function normalizeConfig(array $config): array;

    /**
     * Normalise une valeur reçue avant validation et persistance.
     *
     * @param array<string, mixed> $question
     */
    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed;

    /**
     * Codes de refus stables, vide si la valeur normalisée est acceptable.
     *
     * @param array<string, mixed> $question
     * @return list<string>
     */
    public function validateAnswer(mixed $answer, FormQuestionContext $context): array;

    /**
     * Configuration exposée au renderer, sans donnée interne.
     *
     * @param array<string, mixed> $question
     * @return array<string, mixed>
     */
    public function getPublicConfig(array $question, FormQuestionContext $context): array;
}
