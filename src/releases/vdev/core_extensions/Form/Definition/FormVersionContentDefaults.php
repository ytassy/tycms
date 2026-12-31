<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Definition;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;

/**
 * Construit le contenu initial d'une version et les valeurs de départ d'une saisie.
 *
 * Le contenu créé est un brouillon minimal publiable après avoir renseigné ses
 * libellés : une page, une section, une question texte et le bouton technique.
 */
final class FormVersionContentDefaults
{
    /** Libellés standardisés, modifiables par l'auteur du formulaire. */
    private const DEFAULT_SUCCESS_MESSAGE = [
        'fr' => 'Merci, votre réponse a été enregistrée.',
        'en' => 'Thank you, your answer has been saved.',
    ];

    private const DEFAULT_PREVIOUS_LABEL = [
        'fr' => 'Précédent',
        'en' => 'Previous',
    ];

    private const DEFAULT_NEXT_LABEL = [
        'fr' => 'Suivant',
        'en' => 'Next',
    ];

    private const DEFAULT_SUBMIT_LABEL = [
        'fr' => 'Envoyer',
        'en' => 'Submit',
    ];

    public function __construct(private readonly FormQuestionTypeRegistry $types)
    {
    }

    /** @return array<string, mixed> */
    public function createContent(): array
    {
        $question = $this->questionDefault('form.question.text');
        $submit = $this->technicalDefault('form.technical.submit');

        return [
            'schema_version' => FormVersionContentValidator::SCHEMA_VERSION,
            'pages' => [
                [
                    'id' => $this->uuid(),
                    'kind' => 'page',
                    'title' => '',
                    'sections' => [
                        [
                            'id' => $this->uuid(),
                            'kind' => 'section',
                            'title' => '',
                            'show_title' => false,
                            'elements' => [$question, $submit],
                        ],
                    ],
                ],
            ],
            'rules' => [],
            'evaluation' => null,
            'automations' => ['submission_scenario' => null, 'display_scenario' => null],
            'settings' => [
                'store_responses' => true,
                'show_scenario_result' => false,
                'require_authentication' => false,
                'one_response_per_user' => false,
                'success_message' => self::DEFAULT_SUCCESS_MESSAGE,
                'previous_label' => self::DEFAULT_PREVIOUS_LABEL,
                'next_label' => self::DEFAULT_NEXT_LABEL,
                'max_width' => null,
                'background_color' => null,
                'background_text' => 'dark',
                'after_submit' => ['mode' => 'message', 'redirect_path' => ''],
            ],
        ];
    }

    /**
     * Valeurs initiales d'une saisie : défaut déclaré ou défaut du type.
     *
     * Une question facultative sans réponse vaut `null`, sauf une
     * multi-sélection qui vaut `[]`. Une question obligatoire sans défaut reste
     * nulle : le brouillon peut être incomplet, la soumission non.
     *
     * Les valeurs sont normalisées par le handler : un texte riche est purifié
     * avant d'atteindre le navigateur et une date est mise dans sa forme
     * canonique. Un champ caché est absent : le serveur recalcule sa valeur à
     * la soumission et ne l'expose pas dans les valeurs initiales.
     *
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    public function initialAnswers(array $content, string $locale = 'fr'): array
    {
        $answers = [];

        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (($element['kind'] ?? null) !== 'question') {
                        continue;
                    }

                    $type = (string) ($element['type'] ?? '');

                    if ($type === 'form.question.hidden') {
                        continue;
                    }

                    $definition = $this->types->find($type);
                    $handler = $this->types->handler($type);

                    if ($definition === null || $handler === null || !$definition->hasAnswer) {
                        continue;
                    }

                    $value = array_key_exists('default', $element) && $element['default'] !== null
                        ? $element['default']
                        : $handler->getDefaultAnswer($element);

                    try {
                        $context = new FormQuestionContext(
                            question: $element,
                            content: $content,
                            mode: FormRendererMode::CREATE,
                            locale: $locale,
                        );
                        $value = $handler->normalizeAnswer($value, $context);

                        // Un défaut incohérent avec les bornes du type est
                        // remplacé par le défaut neutre plutôt que rendu faux.
                        if ($handler->validateAnswer($value, $context) !== []) {
                            $value = $handler->getDefaultAnswer($element);
                        }
                    } catch (FormQuestionTypeException) {
                        $value = $handler->getDefaultAnswer($element);
                    }

                    $answers[$element['id']] = $value;
                }
            }
        }

        return $answers;
    }

    /** @return array<string, mixed> */
    private function questionDefault(string $type): array
    {
        $definition = $this->types->find($type);
        $handler = $this->types->handler($type);

        return [
            'id' => $this->uuid(),
            'kind' => 'question',
            'type' => $type,
            'label' => '',
            'help' => '',
            'required' => false,
            'default' => null,
            // Nom stable pour l'automatisation, modifiable dans l'éditeur.
            'technical_name' => 'question_1',
            'validation' => [],
            'config' => $definition !== null && $handler !== null ? $handler->getDefaultConfig() : [],
            'ui' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function technicalDefault(string $type): array
    {
        $definition = $this->types->find($type);
        $handler = $this->types->handler($type);
        $config = $definition !== null && $handler !== null ? $handler->getDefaultConfig() : [];

        // Le bouton reçoit un libellé exploitable tout de suite : l'auteur le
        // modifie dans l'éditeur, la publication exige qu'il reste non vide.
        if ($type === 'form.technical.submit') {
            $config['label'] = self::DEFAULT_SUBMIT_LABEL;
        }

        return [
            'id' => $this->uuid(),
            'kind' => 'technical',
            'type' => $type,
            'config' => $config,
            'ui' => [],
        ];
    }

    /** UUID v4 en minuscules, forme acceptée par le validateur. */
    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
