<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\CoreExts\Form\Models\FormResponse;
use YTassy\Tycms\CoreExts\Form\Models\FormVersion;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormHelpers;

/**
 * Prépare et applique la migration des réponses vers une nouvelle version.
 *
 * L'analyse ne persiste rien. La migration écrit dans la transaction du WF,
 * par lots verrouillés, et échoue en provoquant un rollback si une réponse
 * devient incompatible entre l'analyse et l'écriture.
 */
final class FormMigrationHelper extends BaseHelper
{
    use TraitFormHelpers;

    public const MAX_RESPONSES = 500;
    public const BATCH_SIZE = 100;

    private const REASON_VOLUME = 'FORM_MIGRATION_VOLUME_LIMIT';
    private const REASON_CONTEXT = 'FORM_MIGRATION_CONTEXT_UNSUPPORTED';
    private const REASON_EVALUATION = 'FORM_MIGRATION_EVALUATION_UNSUPPORTED';
    private const REASON_INCOMPATIBLE = 'FORM_MIGRATION_INCOMPATIBLE';
    private const REASON_REQUIRED_DEFAULT = 'FORM_MIGRATION_REQUIRED_DEFAULT';
    private const REASON_VERSION = 'FORM_MIGRATION_VERSION_UNAVAILABLE';

    /**
     * Analyse la migration sans écrire.
     *
     * @param array<string, mixed> $content Contenu cible validé.
     * @return array<string, mixed>
     */
    public function analyze(FormDefinition $definition, FormVersion $target, array $content): array
    {
        $counts = $this->formResponseHelper->countByFormId($definition->id);
        $report = [
            'available' => false,
            'reasons' => [],
            'errors' => [],
            'losses' => [],
            'hidden_cleared' => [],
            'context_unsupported' => [],
            'required_confirmations' => [],
            'counts' => $counts,
            'limit' => self::MAX_RESPONSES,
            'evaluations' => 0,
        ];

        if ($counts['total'] > self::MAX_RESPONSES) {
            $report['reasons'][] = self::REASON_VOLUME;

            return $report;
        }

        $contextUnsupported = $this->contextUnsupported($content);

        if ($contextUnsupported !== []) {
            $report['context_unsupported'] = $contextUnsupported;
            $report['reasons'][] = self::REASON_CONTEXT;
        }

        // Le recalcul d'une évaluation appartient au lot suivant. Tant qu'il
        // n'existe pas, migrer une version évaluée effacerait son instantané.
        if (($content['evaluation'] ?? null) !== null) {
            $report['reasons'][] = self::REASON_EVALUATION;
        }

        $requiredDefaultErrors = $this->requiredDefaultErrors($content, $definition);
        if ($requiredDefaultErrors !== []) {
            $report['errors'] = array_merge($report['errors'], $requiredDefaultErrors);
            $report['reasons'][] = self::REASON_REQUIRED_DEFAULT;
        }

        if ($report['reasons'] !== []) {
            return $report;
        }

        $targetQuestions = $this->questionMap($content);
        $targetIds = array_fill_keys(array_keys($targetQuestions), true);
        $versionCache = [];
        $lossMap = [];
        $hiddenMap = [];
        $errorMap = [];
        $versionMissing = false;
        $offset = 0;

        while (true) {
            $responses = $this->formResponseHelper->listByFormId($definition->id, self::BATCH_SIZE, $offset);

            if ($responses === []) {
                break;
            }

            foreach ($responses as $response) {
                $oldContent = $versionCache[$response->version_id] ?? null;

                if (!array_key_exists($response->version_id, $versionCache)) {
                    $oldVersion = $this->formVersionHelper->findById($response->version_id);
                    $oldContent = $oldVersion !== null
                        ? $this->formVersionHelper->decode($oldVersion->content)
                        : null;
                    $versionCache[$response->version_id] = $oldContent;
                }

                if (!is_array($oldContent)) {
                    $versionMissing = true;
                    continue;
                }

                $conversion = $this->convert($response, $content, $targetQuestions, $targetIds, $oldContent, $definition);

                foreach ($conversion['errors'] as $questionId => $codes) {
                    foreach ($codes as $code) {
                        $errorMap[$questionId . '|' . $code] = [
                            'question_id' => $questionId,
                            'code' => $code,
                        ];
                    }
                }

                foreach ($conversion['losses'] as $questionId => $loss) {
                    $lossMap[$questionId] = $loss;
                }

                foreach ($conversion['hidden'] as $questionId => $hidden) {
                    $hiddenMap[$questionId] = $hidden;
                }
            }

            $offset += self::BATCH_SIZE;
        }

        if ($versionMissing) {
            $report['reasons'][] = self::REASON_VERSION;
        }

        if ($errorMap !== []) {
            $report['errors'] = array_values($errorMap);
            $report['reasons'][] = self::REASON_INCOMPATIBLE;
        }

        $report['losses'] = array_values($lossMap);
        $report['hidden_cleared'] = array_values($hiddenMap);
        $report['required_confirmations'] = array_keys($lossMap);
        $report['available'] = $report['reasons'] === [];

        return $report;
    }

    /**
     * Applique la migration par lots verrouillés.
     *
     * @param array<string, mixed> $content
     * @param list<string> $confirmations
     * @return array<string, mixed>
     *
     * @throws FormRuntimeException si une réponse est devenue incompatible
     */
    public function migrate(
        FormDefinition $definition,
        FormVersion $target,
        array $content,
        array $confirmations,
        ?int $actorId,
    ): array {
        $report = $this->analyze($definition, $target, $content);

        if (!$report['available']) {
            return ['migrated' => 0, 'report' => $report, 'code' => $this->failureCode($report)];
        }

        $missing = array_values(array_diff($report['required_confirmations'], $confirmations));

        if ($missing !== []) {
            return [
                'migrated' => 0,
                'report' => $report,
                'code' => 'FORM_MIGRATION_CONFIRMATION_REQUIRED',
                'missing_confirmations' => $missing,
            ];
        }

        $targetQuestions = $this->questionMap($content);
        $targetIds = array_fill_keys(array_keys($targetQuestions), true);
        $migrated = 0;
        $offset = 0;

        while (true) {
            $responses = $this->formResponseHelper->listByFormIdForUpdate(
                $definition->id,
                self::BATCH_SIZE,
                $offset,
            );

            if ($responses === []) {
                break;
            }

            foreach ($responses as $response) {
                $oldVersion = $this->formVersionHelper->findById($response->version_id);

                if ($oldVersion === null) {
                    throw new FormRuntimeException('migration_version_unavailable');
                }

                $oldContent = $this->formVersionHelper->decode($oldVersion->content);
                $conversion = $this->convert($response, $content, $targetQuestions, $targetIds, $oldContent, $definition);

                if ($conversion['errors'] !== []) {
                    // Une écriture partielle ne doit jamais survivre : le WF et
                    // le runner annulent toute la transaction.
                    throw new FormRuntimeException('migration_incompatible');
                }

                $this->formResponseHelper->migrate(
                    $response->id,
                    $target->id,
                    json_encode($conversion['answers'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    $actorId,
                );

                $migrated++;
            }

            $offset += self::BATCH_SIZE;
        }

        $report['migrated'] = $migrated;

        return ['migrated' => $migrated, 'report' => $report, 'code' => 'FORM_MIGRATION_DONE'];
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, array<string, mixed>> $targetQuestions
     * @param array<string, true> $targetIds
     * @param array<string, mixed> $oldContent
     * @return array{answers: array<string, mixed>, errors: array<string, list<string>>, losses: array<string, array<string, mixed>>, hidden: array<string, array<string, mixed>>}
     */
    private function convert(
        FormResponse $response,
        array $content,
        array $targetQuestions,
        array $targetIds,
        array $oldContent,
        FormDefinition $definition,
    ): array {
        $decoded = json_decode($response->answers, true);
        $answers = is_array($decoded) ? $decoded : [];
        $oldAnswers = $answers;
        $losses = [];

        // Une question supprimée n'entre pas dans le nouveau moteur : sa valeur
        // est signalée comme perte confirmable, puis retirée de la saisie.
        foreach (array_keys($answers) as $questionId) {
            if (isset($targetIds[$questionId])) {
                continue;
            }

            if ($this->hasValue($answers[$questionId])) {
                $losses[$questionId] = $this->questionDescription($questionId, $oldContent);
            }

            unset($answers[$questionId]);
        }

        $context = new FormRuntimeContext(
            content: $content,
            mode: FormRendererMode::EDIT,
            locale: $this->defaultLocale($definition->space_id),
            spaceId: $definition->space_id,
            userId: $response->respondent_user_id,
            allowDisabledOptions: true,
        );

        $result = $this->engine()->normalize($answers, $context);
        $errors = $result->errors();

        if ($response->status === 'draft') {
            foreach ($errors as $questionId => $codes) {
                $filtered = array_values(array_diff($codes, ['required']));

                if ($filtered === []) {
                    unset($errors[$questionId]);
                    continue;
                }

                $errors[$questionId] = $filtered;
            }
        }

        $hidden = [];

        foreach ($targetQuestions as $questionId => $question) {
            if (!$this->hasValue($oldAnswers[$questionId] ?? null)) {
                continue;
            }

            if (!$this->hasValue($result->answers()[$questionId] ?? null)) {
                $hidden[$questionId] = $this->questionDescription($questionId, $content);
            }
        }

        return [
            'answers' => $result->answers(),
            'errors' => $errors,
            'losses' => $losses,
            'hidden' => $hidden,
        ];
    }

    /**
     * Champs cachés de contexte et options dynamiques incompatibles.
     *
     * @param array<string, mixed> $content
     * @return list<string>
     */
    private function contextUnsupported(array $content): array
    {
        $unsupported = [];

        foreach ($this->questionMap($content) as $questionId => $question) {
            if (($question['type'] ?? null) === 'form.question.hidden'
                && ($question['config']['source'] ?? null) === 'context') {
                $unsupported[] = $questionId;
            }

            if (($question['config']['options_source']['mode'] ?? null) === 'automation') {
                $unsupported[] = $questionId;
            }
        }

        return array_values(array_unique($unsupported));
    }

    /**
     * Une nouvelle question obligatoire doit avoir un défaut valide.
     *
     * @param array<string, mixed> $content
     * @return list<array<string, mixed>>
     */
    private function requiredDefaultErrors(array $content, FormDefinition $definition): array
    {
        $plugin = $this->plugin();
        $registry = $plugin?->getQuestionTypeRegistry();
        $errors = [];
        $locale = $this->defaultLocale($definition->space_id);
        $publishedQuestions = [];

        if ($definition->published_version_id !== null) {
            $published = $this->formVersionHelper->findById($definition->published_version_id);

            if ($published !== null) {
                $publishedQuestions = $this->questionMap(
                    $this->formVersionHelper->decode($published->content),
                );
            }
        }

        foreach ($this->questionMap($content) as $questionId => $question) {
            if (($question['required'] ?? false) !== true) {
                continue;
            }

            // Une obligation déjà présente dans la version publiée n'a pas
            // besoin d'un nouveau défaut : les réponses existantes la portent.
            $publishedQuestion = $publishedQuestions[$questionId] ?? null;

            if (is_array($publishedQuestion) && ($publishedQuestion['required'] ?? false) === true) {
                continue;
            }

            $handler = $registry?->handler((string) ($question['type'] ?? ''));

            if ($handler === null) {
                continue;
            }

            $default = array_key_exists('default', $question) && $question['default'] !== null
                ? $question['default']
                : $handler->getDefaultAnswer($question);

            try {
                $context = new FormQuestionContext(
                    question: $question,
                    content: $content,
                    mode: FormRendererMode::EDIT,
                    locale: $locale,
                    spaceId: $definition->space_id,
                    allowDisabledOptions: true,
                );
                $normalized = $handler->normalizeAnswer($default, $context);
                $codes = $handler->validateAnswer($normalized, $context);
            } catch (FormQuestionTypeException) {
                $codes = ['invalid_default'];
            }

            if ($codes !== []) {
                $errors[] = [
                    'question_id' => $questionId,
                    'code' => 'required_default',
                    'params' => ['codes' => $codes],
                ];
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $content
     * @return array<string, array<string, mixed>>
     */
    private function questionMap(array $content): array
    {
        $questions = [];

        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (is_array($element) && ($element['kind'] ?? null) === 'question') {
                        $questions[(string) $element['id']] = $element;
                    }
                }
            }
        }

        return $questions;
    }

    /** @param array<string, mixed> $content @return array<string, mixed> */
    private function questionDescription(string $questionId, array $content): array
    {
        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (is_array($element) && ($element['id'] ?? null) === $questionId) {
                        return [
                            'question_id' => $questionId,
                            'technical_name' => $element['technical_name'] ?? null,
                            'label' => $element['label'] ?? null,
                        ];
                    }
                }
            }
        }

        return ['question_id' => $questionId, 'technical_name' => null, 'label' => null];
    }

    private function hasValue(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }

    /** @param array<string, mixed> $report */
    public function failureCode(array $report): string
    {
        foreach ([
            self::REASON_VOLUME,
            self::REASON_CONTEXT,
            self::REASON_EVALUATION,
            self::REASON_REQUIRED_DEFAULT,
            self::REASON_VERSION,
            self::REASON_INCOMPATIBLE,
        ] as $reason) {
            if (in_array($reason, $report['reasons'], true)) {
                return $reason;
            }
        }

        return self::REASON_INCOMPATIBLE;
    }

    private function defaultLocale(int $spaceId): string
    {
        $locale = $this->coreServices->languages()->getDefaultLocale($spaceId);

        return $locale !== '' ? $locale : 'fr';
    }

    private function engine(): \YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeEngine
    {
        return $this->plugin()?->getRuntimeEngine()
            ?? throw new \RuntimeException('Le moteur de formulaire est indisponible.');
    }

    private function plugin(): ?Plugin
    {
        $plugin = $this->app->getExtensions()['plg_form'] ?? null;

        return $plugin instanceof Plugin ? $plugin : null;
    }
}
