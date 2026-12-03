<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Traits;

use YTassy\Tycms\CoreExts\Form\Helper\FormConsumedTokenHelper;
use YTassy\Tycms\CoreExts\Form\Helper\FormDefinitionHelper;
use YTassy\Tycms\CoreExts\Form\Helper\FormMigrationHelper;
use YTassy\Tycms\CoreExts\Form\Helper\FormRateLimiter;
use YTassy\Tycms\CoreExts\Form\Helper\FormResponseBindingHelper;
use YTassy\Tycms\CoreExts\Form\Helper\FormResponseHelper;
use YTassy\Tycms\CoreExts\Form\Helper\FormVersionHelper;

/**
 * Accès typés aux helpers internes de `plg_form`.
 *
 * Un WF compose ce trait et appelle `$this->formDefinitionHelper` ou
 * `$this->formVersionHelper` ; il ne passe jamais par `getSharedExtensionsClass`
 * directement.
 */
trait TraitFormHelpers
{
    protected FormDefinitionHelper $formDefinitionHelper {
        get => $this->getSharedExtensionsClass(FormDefinitionHelper::class);
    }

    protected FormVersionHelper $formVersionHelper {
        get => $this->getSharedExtensionsClass(FormVersionHelper::class);
    }

    protected FormResponseHelper $formResponseHelper {
        get => $this->getSharedExtensionsClass(FormResponseHelper::class);
    }

    protected FormConsumedTokenHelper $formConsumedTokenHelper {
        get => $this->getSharedExtensionsClass(FormConsumedTokenHelper::class);
    }

    protected FormResponseBindingHelper $formResponseBindingHelper {
        get => $this->getSharedExtensionsClass(FormResponseBindingHelper::class);
    }

    protected FormRateLimiter $formRateLimiter {
        get => $this->getSharedExtensionsClass(FormRateLimiter::class);
    }

    protected FormMigrationHelper $formMigrationHelper {
        get => $this->getSharedExtensionsClass(FormMigrationHelper::class);
    }
}
