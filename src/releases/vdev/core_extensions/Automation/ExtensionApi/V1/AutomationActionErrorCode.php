<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** Codes d'échec stables utilisables par les handlers d'action. */
final class AutomationActionErrorCode
{
    public const TYPE_ERROR = 'TYPE_ERROR';
    public const INVALID_ARGUMENT = 'INVALID_ARGUMENT';
    public const ACTION_FAILED = 'ACTION_FAILED';
    public const ACTION_UNAVAILABLE = 'ACTION_UNAVAILABLE';
    public const INVALID_VALUE = 'INVALID_VALUE';
    public const LIMIT_EXCEEDED = 'LIMIT_EXCEEDED';

    private function __construct()
    {
    }
}
