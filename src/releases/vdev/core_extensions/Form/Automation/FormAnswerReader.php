<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Automation;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Form\Models\FormResponse;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormHelpers;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

/**
 * Lecture ciblée des réponses pour une action d'automatisation.
 *
 * L'ACL est portée par la définition de l'action ; ce lecteur vérifie seulement
 * que la réponse appartient au Space du scénario et que la question existe.
 */
final class FormAnswerReader extends BaseHelper
{
    use TraitFormHelpers;

    /** @return array<string, mixed> */
    public function read(FormResponse $response, int $spaceId, string $questionId): mixed
    {
        $this->assertResponseSpace($response, $spaceId);
        $questions = $this->questions($response);
        $question = $this->resolveQuestion($questions, $questionId);
        $answers = json_decode($response->answers, true);
        $value = is_array($answers) ? ($answers[$questionId] ?? null) : null;

        if (($question['type'] ?? null) === 'form.question.rich_text' && is_string($value)) {
            return HtmlSanitizer::sanitize($value);
        }

        return $value;
    }

    /**
     * @param list<string> $questionIds
     * @return array<string, mixed>
     */
    public function readMany(FormResponse $response, int $spaceId, array $questionIds): array
    {
        $this->assertResponseSpace($response, $spaceId);
        $questions = $this->questions($response);
        $answers = json_decode($response->answers, true);
        $answers = is_array($answers) ? $answers : [];
        $result = [];

        foreach ($questionIds as $questionId) {
            $question = $this->resolveQuestion($questions, $questionId);
            $value = $answers[$question['id']] ?? null;
            $result[$questionId] = ($question['type'] ?? null) === 'form.question.rich_text' && is_string($value)
                ? HtmlSanitizer::sanitize($value)
                : $value;
        }

        return $result;
    }

    /**
     * Repli pour une réponse encore dans la transaction de soumission.
     *
     * L'application Auteur d'un scénario possède sa propre connexion et ne voit
     * pas la ligne non commitée. Le payload transmet toujours les valeurs par
     * nom technique ; cette lecture ne remplace pas une réponse persistée.
     *
     * @param array<string, mixed> $input
     */
    public function readTransient(array $input, string $reference): mixed
    {
        $answers = $input['answers'] ?? null;

        if (!is_array($answers) || !array_key_exists($reference, $answers)) {
            throw new \RuntimeException('Question introuvable dans la charge utile de soumission.');
        }

        return $answers[$reference];
    }

    /**
     * Résout une question par UUID ou par nom technique stable.
     *
     * @param array<string, array<string, mixed>> $questions
     * @return array<string, mixed>
     */
    private function resolveQuestion(array $questions, string $reference): array
    {
        if (isset($questions[$reference])) {
            return $questions[$reference];
        }

        foreach ($questions as $question) {
            if (($question['technical_name'] ?? null) === $reference) {
                return $question;
            }
        }

        throw new \RuntimeException('Question introuvable dans la version de cette réponse.');
    }

    private function assertResponseSpace(FormResponse $response, int $spaceId): void
    {
        if ($response->space_id !== $spaceId) {
            throw new \RuntimeException('Cette réponse appartient à un autre Space.');
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function questions(FormResponse $response): array
    {
        $version = $this->formVersionHelper->findById($response->version_id);

        if ($version === null) {
            throw new \RuntimeException('Version de la réponse introuvable.');
        }

        $content = $this->formVersionHelper->decode($version->content);
        $questions = [];

        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (($element['kind'] ?? null) === 'question' && is_string($element['id'] ?? null)) {
                        $questions[$element['id']] = $element;
                    }
                }
            }
        }

        return $questions;
    }
}
