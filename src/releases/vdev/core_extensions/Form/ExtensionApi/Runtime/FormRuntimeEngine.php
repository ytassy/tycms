<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionTypeException;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;

/**
 * Normalise et valide les réponses d'une version.
 *
 * Le moteur ne lit ni la base, ni la requête, ni une ACL : il reçoit un contenu
 * validé et un contexte fiable, puis applique les handlers de type. Les
 * conditions et l'évaluation arrivent avec leurs lots ; tant qu'elles ne sont
 * pas livrées, le WF doit refuser une version qui en contient.
 */
final class FormRuntimeEngine
{
    public function __construct(private readonly FormQuestionTypeRegistry $types)
    {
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

        foreach ($questions as $questionId => $question) {
            $this->normalizeQuestion($questionId, $question, $input, $context, $result);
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
     * @param array<string, mixed> $question
     * @param array<string, mixed> $input
     */
    private function normalizeQuestion(
        string $questionId,
        array $question,
        array $input,
        FormRuntimeContext $context,
        FormRuntimeResult $result,
    ): void {
        $type = (string) ($question['type'] ?? '');
        $handler = $this->types->handler($type);
        $definition = $this->types->find($type);

        // Un type absent conserve la clé mais ne peut ni normaliser ni valider.
        if ($handler === null || $definition === null) {
            $result->setAnswer($questionId, null);
            $result->addError($questionId, 'unavailable_type');

            return;
        }

        $questionContext = new FormQuestionContext(
            question: $question,
            content: $context->content,
            mode: $context->mode,
            locale: $context->locale,
            options: $context->optionsByQuestion[$questionId] ?? [],
            spaceId: $context->spaceId,
            serverData: $context->serverData,
        );

        // Une clé absente prend le défaut de la version ; une clé présente à
        // `null` reste nulle, car l'utilisateur a volontairement effacé.
        $raw = array_key_exists($questionId, $input)
            ? $input[$questionId]
            : ($question['default'] ?? $handler->getDefaultAnswer($question));

        try {
            $value = $handler->normalizeAnswer($raw, $questionContext);
        } catch (FormQuestionTypeException $exception) {
            $result->setAnswer($questionId, $handler->getDefaultAnswer($question));
            $result->addError($questionId, $exception->errorCode);

            return;
        }

        $result->setAnswer($questionId, $value);

        foreach ($handler->validateAnswer($value, $questionContext) as $code) {
            $result->addError($questionId, $code);
        }
    }
}
