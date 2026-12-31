<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

/** Lecture de la configuration d’une extension pour un Space. */
interface ExtensionConfig
{
    /** @return array<string, mixed> */
    public function getParams(string $extension, int $spaceId): array;
}
