<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Job;

/** Enregistrement public d'un type de job. */
interface JobRegistry
{
    public function register(JobType $type): void;
}
