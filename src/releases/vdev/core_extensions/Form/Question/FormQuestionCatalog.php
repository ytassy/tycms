<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormNodeKind;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionTypeDefinition;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\IFormQuestionTypeProvider;
use YTassy\Tycms\CoreExts\Form\Question\Native\CheckboxQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\EmailQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\NumberQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\RadioQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\SelectQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticHeadingType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticSeparatorType;
use YTassy\Tycms\CoreExts\Form\Question\Native\StaticTextType;
use YTassy\Tycms\CoreExts\Form\Question\Native\SubmitTechnicalType;
use YTassy\Tycms\CoreExts\Form\Question\Native\TextareaQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\Native\TextQuestionType;

/**
 * Catalogue des types natifs du premier lot.
 *
 * Il ne contient ni texte riche, ni date, ni évaluation, ni captcha : ces types
 * arrivent avec leur propre lot et ne doivent pas être annoncés avant.
 */
final class FormQuestionCatalog implements IFormQuestionTypeProvider
{
    /**
     * Enregistre les types natifs comme n'importe quel fournisseur.
     */
    public function formOnRegisterQuestionTypes(FormQuestionTypeRegistry $registry): void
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
                label: 'Titre',
                category: 'Mise en page',
                handlerClass: StaticHeadingType::class,
                nodeKind: $static,
                contentKey: 'content',
                hasAnswer: false,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.static.text',
                label: 'Paragraphe',
                category: 'Mise en page',
                handlerClass: StaticTextType::class,
                nodeKind: $static,
                contentKey: 'content',
                hasAnswer: false,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.static.separator',
                label: 'Séparateur',
                category: 'Mise en page',
                handlerClass: StaticSeparatorType::class,
                nodeKind: $static,
                contentKey: null,
                hasAnswer: false,
            ),

            // Saisie simple.
            new FormQuestionTypeDefinition(
                id: 'form.question.text',
                label: 'Texte court',
                category: 'Texte',
                handlerClass: TextQuestionType::class,
                nodeKind: $question,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.textarea',
                label: 'Texte long',
                category: 'Texte',
                handlerClass: TextareaQuestionType::class,
                nodeKind: $question,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.email',
                label: 'E-mail',
                category: 'Texte',
                handlerClass: EmailQuestionType::class,
                nodeKind: $question,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.number',
                label: 'Nombre',
                category: 'Texte',
                handlerClass: NumberQuestionType::class,
                nodeKind: $question,
            ),

            // Choix unique ou multiple.
            new FormQuestionTypeDefinition(
                id: 'form.question.select',
                label: 'Liste déroulante',
                category: 'Choix',
                handlerClass: SelectQuestionType::class,
                nodeKind: $question,
                maxOptions: 500,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.radio',
                label: 'Choix unique',
                category: 'Choix',
                handlerClass: RadioQuestionType::class,
                nodeKind: $question,
                maxOptions: 500,
            ),
            new FormQuestionTypeDefinition(
                id: 'form.question.checkbox',
                label: 'Choix multiples',
                category: 'Choix',
                handlerClass: CheckboxQuestionType::class,
                nodeKind: $question,
                maxOptions: 500,
            ),

            // Action technique : un seul bouton de soumission par version.
            new FormQuestionTypeDefinition(
                id: 'form.technical.submit',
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
