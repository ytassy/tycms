<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Users\User;

/** Lecture des comptes utilisateurs. */
interface Users
{
    public function getUser(?int $id = null, bool $returnNull = true): ?User;

    public function getByEmail(?string $email = null, bool $returnNull = true): ?User;

    public function isActive(int $userId): bool;
}
