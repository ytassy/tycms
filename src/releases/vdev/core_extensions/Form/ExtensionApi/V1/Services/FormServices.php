<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormPublicRuntime;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormResponseService;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeEngine;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormVersions;

/** Point d’entrée des services runtime fournis par `plg_form`. */
interface FormServices
{
    public function publicRuntime(): FormPublicRuntime;

    public function runtimeEngine(): FormRuntimeEngine;

    public function responses(): FormResponseService;

    public function versions(): FormVersions;
}
