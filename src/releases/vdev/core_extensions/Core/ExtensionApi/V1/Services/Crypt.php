<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

/** Chiffrement symétrique des données d’extension. */
interface Crypt
{
    public function encrypt(string $plainText, string $purpose = 'generic:v1', ?string $password = null): string;

    public function decrypt(string $encrypted, string $purpose = 'generic:v1', ?string $password = null): string;
}
