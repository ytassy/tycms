<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1;

use YTassy\Tycms\Extensions\BaseTemplate as ExtensionsBaseTemplate;

/** Base publique des templates d’extension. */
abstract class BaseTemplate extends ExtensionsBaseTemplate
{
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
