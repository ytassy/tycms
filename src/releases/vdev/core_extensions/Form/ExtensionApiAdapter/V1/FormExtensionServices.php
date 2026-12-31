<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormPublicRuntime;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormResponseService;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeEngine;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormVersions;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Services\FormServices;
use YTassy\Tycms\CoreExts\Form\Plugin;

final class FormExtensionServices extends BaseApplicationItem implements FormServices
{
    public function publicRuntime(): FormPublicRuntime
    {
        return $this->plugin()->getPublicRuntime();
    }

    public function runtimeEngine(): FormRuntimeEngine
    {
        return $this->plugin()->getRuntimeEngine();
    }

    public function responses(): FormResponseService
    {
        return $this->plugin()->getResponseService();
    }

    public function versions(): FormVersions
    {
        return $this->plugin()->getVersionReader();
    }

    private function plugin(): Plugin
    {
        $plugin = $this->app->getExtensions()['plg_form'] ?? null;

        if (!$plugin instanceof Plugin) {
            throw new \LogicException('Le plugin Form n’est pas chargé.');
        }

        return $plugin;
    }
}
