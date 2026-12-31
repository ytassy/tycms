<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

/** Normalisation et validation des réponses d’une version. */
interface FormRuntimeEngine
{
    /** @param array<string, mixed> $input */
    public function normalize(array $input, FormRuntimeContext $context): FormRuntimeResult;
}
