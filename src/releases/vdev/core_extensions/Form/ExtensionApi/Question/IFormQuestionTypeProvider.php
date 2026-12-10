<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\Question;

use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;

/**
 * Fournisseur de types de question.
 *
 * Une extension qui peut fonctionner sans `plg_form` vérifie sa présence avant
 * de charger la classe qui implémente cette interface. Le registre refuse un
 * type déclaré alors qu'aucun fournisseur n'est en cours d'enregistrement.
 */
interface IFormQuestionTypeProvider
{
    public function formOnRegisterQuestionTypes(FormQuestionTypeRegistry $registry): void;
}
