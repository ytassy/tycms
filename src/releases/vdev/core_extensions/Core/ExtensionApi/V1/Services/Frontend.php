<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

/** Informations frontend utiles aux réponses HTML. */
interface Frontend
{
    public function cspNonce(): ?string;

    /** @return list<string> */
    public function developmentOrigins(): array;

    public function renderTags(): string;

    public function jobTrafficTag(): string;
}
