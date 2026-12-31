<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormVersionView;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormVersions;
use YTassy\Tycms\CoreExts\Form\Mapper\V1\FormVersionMapper;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\CoreExts\Form\Models\FormVersion;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormHelpers;

final class FormVersionReader extends BaseHelper implements FormVersions
{
    use TraitFormHelpers;

    public function publishedVersion(int $formId): ?FormVersionView
    {
        if ($formId <= 0) {
            return null;
        }

        $definition = $this->formDefinitionHelper->findById($formId);
        if ($definition === null || $definition->published_version_id === null) {
            return null;
        }

        $version = $this->formVersionHelper->findById($definition->published_version_id);
        if ($version === null || $version->status !== 'published' || $version->form_id !== $definition->id) {
            return null;
        }

        return $this->view($definition, $version);
    }

    public function version(int $formId, int $versionId): ?FormVersionView
    {
        if ($formId <= 0 || $versionId <= 0) {
            return null;
        }

        $definition = $this->formDefinitionHelper->findById($formId);
        if ($definition === null) {
            return null;
        }

        $version = $this->formVersionHelper->findById($versionId);
        if ($version === null || $version->form_id !== $definition->id) {
            return null;
        }

        return $this->view($definition, $version);
    }

    private function view(FormDefinition $definition, FormVersion $version): FormVersionView
    {
        return FormVersionMapper::toView(
            $definition,
            $version,
            $this->formVersionHelper->decode($version->content),
        );
    }
}
