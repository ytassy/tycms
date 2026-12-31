<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

/** Application des shortcodes publics à un contenu HTML. */
interface Shortcodes
{
    public function applyShortCodes(string $html, ?int $spaceId = null): string;
}
