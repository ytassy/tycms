<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question;

/** Registre transmis à un fournisseur pendant l’enregistrement de ses types. */
interface FormQuestionTypes
{
    public function register(FormQuestionTypeDefinition $definition): void;
}
