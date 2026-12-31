<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

final class AutomationPrincipalType
{
    public const USER = 'user';
    public const SERVICE = 'service';
    public const ANONYMOUS = 'anonymous';

    private function __construct()
    {
    }
}
