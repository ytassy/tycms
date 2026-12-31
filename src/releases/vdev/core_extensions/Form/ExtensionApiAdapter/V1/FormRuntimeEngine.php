<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1;

use YTassy\Tycms\CoreExts\Form\Conditions\FormRuleActionExecutor;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeEngine as FormRuntimeEngineContract;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeResult;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;

/**
 * Normalise et valide les réponses d'une version.
 *
 * Le moteur ne lit ni la base, ni la requête, ni une ACL : il reçoit un contenu
 * validé et un contexte fiable, puis applique les handlers de type et les
 * règles de conditions. Les conditions sont évaluées sur les réponses
 * initiales, puis les valeurs contrôlées et la visibilité sont appliquées en
 * une seule passe déterministe.
 */
final class FormRuntimeEngine implements FormRuntimeEngineContract
{
    private readonly FormRuleActionExecutor $conditions;

    public function __construct(private readonly FormQuestionTypeRegistry $types)
    {
        $this->conditions = new FormRuleActionExecutor();
    }

    /**
     * @param array<string, mixed> $input Valeurs reçues, indexées par identifiant de question.
     */
    public function normalize(array $input, FormRuntimeContext $context): FormRuntimeResult
    {
        $result = new FormRuntimeResult();
        $questions = $this->questions($context->content);

        // Une clé reçue qui ne correspond à aucune question est une tentative
        // de contournement du schéma : elle est signalée et ignorée.
        foreach (array_keys($input) as $key) {
            if (!array_key_exists((string) $key, $questions)) {
                $result->addError((string) $key, 'unknown_question');
            }
        }

        $initialAnswers = [];
        $initialErrors = [];

        foreach ($questions as $questionId => $question) {
            [$value, $codes] = $this->normalizeQuestion($question, $input, $context, $questionId);
            $initialAnswers[$questionId] = $value;
            $initialErrors[$questionId] = $codes;
        }

        // Toutes les conditions lisent ces valeurs initiales, jamais les
        // valeurs calculées : aucune cascade et aucun point fixe.
        $conditions = $this->conditions->execute($context->content, $initialAnswers);

        foreach ($questions as $questionId => $question) {
            if (!$conditions->isVisible($questionId)) {
                // Une question masquée est persistée à null ; ses erreurs de
                // saisie et ses obligations ne s'appliquent plus.
                $result->setAnswer($questionId, null);
                continue;
            }

            if ($conditions->isControlled($questionId)) {
                [$value, $codes] = $this->normalizeControlledValue(
                    $question,
                    $conditions->controlledValue($questionId),
                    $context,
                    $questionId,
                );
                $result->setAnswer($questionId, $value);

                foreach ($codes as $code) {
                    $result->addError($questionId, $code);
                }

                continue;
            }

            $result->setAnswer($questionId, $initialAnswers[$questionId]);

            foreach ($initialErrors[$questionId] as $code) {
                $result->addError($questionId, $code);
            }
        }

        return $result;
    }

    /**
     * Questions de la version, dans l'ordre du contenu.
     *
     * @param array<string, mixed> $content
     * @return array<string, array<string, mixed>>
     */
    private function questions(array $content): array
    {
        $questions = [];

        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (($element['kind'] ?? null) !== 'question') {
                        continue;
                    }

                    $questions[(string) $element['id']] = $element;
                }
            }
        }

        return $questions;
    }

    /**
     * Normalise la saisie initiale d'une question.
     *
     * @param array<string, mixed> $question
     * @param array<string, mixed> $input
     * @return array{0: mixed, 1: list<string>}
     */
    private function normalizeQuestion(
        array $question,
        array $input,
        FormRuntimeContext $context,
        string $questionId,
    ): array {
        $handler = $this->types->handler((string) ($question['type'] ?? ''));
        $definition = $this->types->find((string) ($question['type'] ?? ''));

        // Un type absent conserve la clé mais ne peut ni normaliser ni valider.
        if ($handler === null || $definition === null) {
            return [null, ['unavailable_type']];
        }

        $questionContext = $this->questionContext($question, $context, $questionId);

        // Une clé absente prend le défaut de la version ; une clé présente à
        // `null` reste nulle, car l'utilisateur a volontairement effacé.
        $raw = array_key_exists($questionId, $input)
            ? $input[$questionId]
            : ($question['default'] ?? $handler->getDefaultAnswer($question));

        try {
            $value = $handler->normalizeAnswer($raw, $questionContext);
        } catch (FormQuestionTypeException $exception) {
            return [$handler->getDefaultAnswer($question), [$exception->errorCode]];
        }

        return [$value, $handler->validateAnswer($value, $questionContext)];
    }

    /**
     * Normalise la valeur calculée par une règle active.
     *
     * @param array<string, mixed> $question
     * @return array{0: mixed, 1: list<string>}
     */
    private function normalizeControlledValue(
        array $question,
        mixed $raw,
        FormRuntimeContext $context,
        string $questionId,
    ): array {
        $handler = $this->types->handler((string) ($question['type'] ?? ''));
        $definition = $this->types->find((string) ($question['type'] ?? ''));

        if ($handler === null || $definition === null) {
            return [null, ['unavailable_type']];
        }

        $questionContext = $this->questionContext($question, $context, $questionId);
        $type = (string) ($question['type'] ?? '');

        // `controlled` est le seul mode de champ caché ciblable par une règle.
        // Sa valeur est une chaîne calculée côté serveur, jamais une saisie.
        if ($type === 'form.question.hidden' && ($question['config']['source'] ?? null) === 'controlled') {
            if ($raw !== null && !is_string($raw)) {
                return [null, ['invalid_type']];
            }

            return [$raw, $handler->validateAnswer($raw, $questionContext)];
        }

        try {
            $value = $handler->normalizeAnswer($raw, $questionContext);
        } catch (FormQuestionTypeException $exception) {
            return [$handler->getDefaultAnswer($question), [$exception->errorCode]];
        }

        return [$value, $handler->validateAnswer($value, $questionContext)];
    }

    /**
     * @param array<string, mixed> $question
     */
    private function questionContext(
        array $question,
        FormRuntimeContext $context,
        string $questionId,
    ): FormQuestionContext {
        return new FormQuestionContext(
            question: $question,
            content: $context->content,
            mode: $context->mode,
            locale: $context->locale,
            options: $context->optionsByQuestion[$questionId] ?? [],
            spaceId: $context->spaceId,
            serverData: $context->serverData,
            allowDisabledOptions: $context->allowDisabledOptions,
        );
    }
}
