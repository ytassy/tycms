<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Traits;

use YTassy\Tycms\CoreExts\Form\WF\WFFormDefinition;
use YTassy\Tycms\CoreExts\Form\WF\WFFormResponse;
use YTassy\Tycms\CoreExts\Form\WF\WFFormSubmission;

/**
 * Accès typé aux workflows de `plg_form`.
 *
 * Le contrôleur délègue à ces workflows ; il ne décide ni ACL ni règle métier.
 */
trait TraitFormWF
{
    protected WFFormDefinition $wfFormDefinition {
        get => $this->getSharedExtensionsClass(WFFormDefinition::class);
    }

    protected WFFormSubmission $wfFormSubmission {
        get => $this->getSharedExtensionsClass(WFFormSubmission::class);
    }

    protected WFFormResponse $wfFormResponse {
        get => $this->getSharedExtensionsClass(WFFormResponse::class);
    }
}
