<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1;

use YTassy\Tycms\Extensions\BaseTemplate as ExtensionsBaseTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitCoreServices;

/** Base publique des templates d’extension. */
abstract class BaseTemplate extends ExtensionsBaseTemplate
{
    use TraitCoreServices;

    /** @return array<string, mixed> Configuration globale transmise à la RIA. */
    protected function getRiaGlobalVariable(): array
    {
        return $this->coreServices->templates()
            ->getRiaGlobalVariables($this->getEditorColorVariables());
    }

    /** Variables globales de couleur ; les valeurs restent définies par le CSS du thème. */
    public function getEditorColorVariables(): array
    {
        return [
            ['variable' => '--bs-primary', 'label' => 'Principale'],
            ['variable' => '--bs-secondary', 'label' => 'Secondaire'],
            ['variable' => '--bs-success', 'label' => 'Succès'],
            ['variable' => '--bs-info', 'label' => 'Information'],
            ['variable' => '--bs-warning', 'label' => 'Avertissement'],
            ['variable' => '--bs-danger', 'label' => 'Danger'],
            ['variable' => '--bs-body-color', 'label' => 'Texte'],
            ['variable' => '--bs-heading-color', 'label' => 'Titres'],
        ];
    }
}
