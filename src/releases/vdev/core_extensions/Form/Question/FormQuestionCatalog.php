<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormContentFormat;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormNodeKind;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeDefinition;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypes;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\IFormQuestionTypeProvider;
use YTassy\Tycms\CoreExts\Form\Question\Native\CaptchaTechnicalType;
use YTassy\Tycms\CoreExts\Form\Question\Native\CheckboxQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\ColorQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\CountryQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\DateTimeQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\EmailQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\HiddenQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\LegalQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\NumberQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\RadioQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\RatingQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\RichTextQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\SelectQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\SliderQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticHeadingType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticHtmlType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticSeparatorType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticSpacerType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticTextType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticVideoType;
use YTassy\Tycms\CoreExts\Form\Question\Native\SubmitTechnicalType;
use YTassy\Tycms\CoreExts\Form\Question\Native\TelephoneQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\TextareaQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\TextQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\UrlQuestionType;

/**
 * Catalogue des types natifs.
 *
 * Les types sont annoncés au validateur, à l'éditeur et au renderer par ce
 * registre unique. Les types spécialisés du lot 2 sont ajoutés ici au fur et à
 * mesure de leur livraison ; aucun type non livré n'est exposé.
 */
final class FormQuestionCatalog implements IFormQuestionTypeProvider
{
    /** Icône d'éditeur par catégorie de type. */
    private const CATEGORY_ICONS = [
        'Mise en page' => 'fa-solid fa-shapes',
        'Texte' => 'fa-solid fa-font',
        'Choix' => 'fa-solid fa-list',
        'Spécialisé' => 'fa-solid fa-star',
        'Action' => 'fa-solid fa-bolt',
    ];

    /** Icône de catégorie, avec un repli neutre pour une extension. */
    public static function categoryIcon(string $category): string
    {
        return self::CATEGORY_ICONS[$category] ?? 'fa-solid fa-plus';
    }

    /**
     * Enregistre les types natifs comme n'importe quel fournisseur.
     */
    public function formOnRegisterQuestionTypes(FormQuestionTypes $registry): void
    {
        foreach (self::definitions() as $definition) {
            $registry->register($definition);
        }
    }

    /** @return list<FormQuestionTypeDefinition> */
    public static function definitions(): array
    {
        $question = FormNodeKind::QUESTION;
        $static = FormNodeKind::STATIC;
        $technical = FormNodeKind::TECHNICAL;

        return [
            // Mise en page : contenu non répondant.
            new FormQuestionTypeDefinition(
                id: 'form.static.heading',
                icon: 'fa-solid fa-heading',
                label: 'Titre',
                category: 'Mise en page',
                handlerClass: StaticHeadingType::class,
                nodeKind: $static,
                uiKeys: ['cols', 'css_class'],
                contentKey: 'content',
                hasAnswer: false,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.static.text',
                icon: 'fa-solid fa-paragraph',
                label: 'Paragraphe',
                category: 'Mise en page',
                handlerClass: StaticTextType::class,
                nodeKind: $static,
                uiKeys: ['cols', 'css_class'],
                contentKey: 'content',
                hasAnswer: false,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.static.html',
                icon: 'fa-solid fa-code',
                label: 'Texte riche',
                category: 'Mise en page',
                handlerClass: StaticHtmlType::class,
                nodeKind: $static,
                contentKey: 'content',
                contentFormat: FormContentFormat::HTML,
                hasAnswer: false,
                uiKeys: ['cols', 'css_class'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.static.separator',
                icon: 'fa-solid fa-minus',
                label: 'Séparateur',
                category: 'Mise en page',
                handlerClass: StaticSeparatorType::class,
                nodeKind: $static,
                uiKeys: ['cols', 'css_class'],
                contentKey: null,
                hasAnswer: false,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.static.video',
                icon: 'fa-solid fa-video',
                label: 'Vidéo',
                category: 'Mise en page',
                handlerClass: StaticVideoType::class,
                nodeKind: $static,
                uiKeys: ['cols', 'css_class'],
                contentKey: null,
                hasAnswer: false,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.static.spacer',
                icon: 'fa-solid fa-arrows-up-down',
                label: 'Espaceur',
                category: 'Mise en page',
                handlerClass: StaticSpacerType::class,
                nodeKind: $static,
                uiKeys: ['cols', 'css_class'],
                contentKey: null,
                hasAnswer: false,
            ),

            // Saisie simple.
            new FormQuestionTypeDefinition(
                id: 'form.question.text',
                icon: 'fa-solid fa-font',
                label: 'Texte court',
                category: 'Texte',
                handlerClass: TextQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class', 'placeholder'],
                localizedUiPaths: ['placeholder'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.textarea',
                icon: 'fa-solid fa-align-left',
                label: 'Texte long',
                category: 'Texte',
                handlerClass: TextareaQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class', 'placeholder', 'rows'],
                localizedUiPaths: ['placeholder'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.email',
                icon: 'fa-solid fa-envelope',
                label: 'E-mail',
                category: 'Texte',
                handlerClass: EmailQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class', 'placeholder'],
                localizedUiPaths: ['placeholder'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.number',
                icon: 'fa-solid fa-hashtag',
                label: 'Nombre',
                category: 'Texte',
                handlerClass: NumberQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class', 'placeholder'],
                localizedUiPaths: ['placeholder'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.telephone',
                icon: 'fa-solid fa-phone',
                label: 'Téléphone',
                category: 'Texte',
                handlerClass: TelephoneQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class', 'placeholder'],
                localizedUiPaths: ['placeholder'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.url',
                icon: 'fa-solid fa-link',
                label: 'URL',
                category: 'Texte',
                handlerClass: UrlQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class', 'placeholder'],
                localizedUiPaths: ['placeholder'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.rich_text',
                icon: 'fa-solid fa-pen-nib',
                label: 'Texte riche',
                category: 'Texte',
                handlerClass: RichTextQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'css_class'],
            ),

            // Choix et saisies spécialisées.
            new FormQuestionTypeDefinition(
                id: 'form.question.country',
                icon: 'fa-solid fa-earth-europe',
                label: 'Pays',
                category: 'Choix',
                handlerClass: CountryQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class', 'placeholder'],
                localizedUiPaths: ['placeholder'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.color',
                icon: 'fa-solid fa-palette',
                label: 'Couleur',
                category: 'Spécialisé',
                handlerClass: ColorQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.datetime',
                icon: 'fa-solid fa-calendar-days',
                label: 'Date et heure',
                category: 'Spécialisé',
                handlerClass: DateTimeQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'size', 'css_class'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.legal',
                icon: 'fa-solid fa-scale-balanced',
                label: 'Consentement légal',
                category: 'Spécialisé',
                handlerClass: LegalQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'css_class'],
                localizedConfigPaths: ['text'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.rating',
                icon: 'fa-solid fa-star',
                label: 'Notation',
                category: 'Spécialisé',
                handlerClass: RatingQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'css_class'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.slider',
                icon: 'fa-solid fa-sliders',
                label: 'Curseur',
                category: 'Spécialisé',
                handlerClass: SliderQuestionType::class,
                nodeKind: $question,
                uiKeys: ['cols', 'css_class'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.hidden',
                icon: 'fa-solid fa-eye-slash',
                label: 'Champ caché',
                category: 'Spécialisé',
                handlerClass: HiddenQuestionType::class,
                nodeKind: $question,
                uiKeys: [],
            ),

            // Choix unique ou multiple.
            new FormQuestionTypeDefinition(
                id: 'form.question.select',
                icon: 'fa-solid fa-caret-down',
                label: 'Liste déroulante',
                category: 'Choix',
                handlerClass: SelectQuestionType::class,
                nodeKind: $question,
                maxOptions: 500,
                uiKeys: ['cols', 'size', 'css_class', 'placeholder'],
                localizedUiPaths: ['placeholder'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.radio',
                icon: 'fa-solid fa-circle-dot',
                label: 'Choix unique',
                category: 'Choix',
                handlerClass: RadioQuestionType::class,
                nodeKind: $question,
                maxOptions: 500,
                uiKeys: ['cols', 'size', 'css_class', 'layout'],
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.checkbox',
                icon: 'fa-solid fa-square-check',
                label: 'Choix multiples',
                category: 'Choix',
                handlerClass: CheckboxQuestionType::class,
                nodeKind: $question,
                maxOptions: 500,
                uiKeys: ['cols', 'size', 'css_class', 'layout'],
            ),

            // Action technique : un seul bouton de soumission par version.
            new FormQuestionTypeDefinition(
                id: 'form.technical.captcha',
                icon: 'fa-solid fa-shield-halved',
                label: 'Captcha anti-robot',
                category: 'Action',
                handlerClass: CaptchaTechnicalType::class,
                nodeKind: $technical,
                contentKey: null,
                hasAnswer: false,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.technical.submit',
                icon: 'fa-solid fa-paper-plane',
                label: 'Bouton de soumission',
                category: 'Action',
                handlerClass: SubmitTechnicalType::class,
                nodeKind: $technical,
                contentKey: null,
                hasAnswer: false,
                localizedConfigPaths: ['label'],
            ),
        ];
    }
}
