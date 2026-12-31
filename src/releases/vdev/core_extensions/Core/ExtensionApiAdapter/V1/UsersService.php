<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\UserHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Users;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Users\User;
use YTassy\Tycms\Session\SessionManager;

final class UsersService extends BaseApplicationItem implements Users
{
    public function getUser(?int $id = null, bool $returnNull = true): ?User
    {
        return $this->toUser($this->helper()->getUser($id, $returnNull));
    }

    public function getByEmail(?string $email = null, bool $returnNull = true): ?User
    {
        return $this->toUser($this->helper()->getByEmail($email, $returnNull));
    }

    public function isActive(int $userId): bool
    {
        return $this->getSharedExtensionsClass(SessionManager::class)->isUserActive($userId);
    }

    private function helper(): UserHelper
    {
        return $this->getSharedExtensionsClass(UserHelper::class);
    }

    private function toUser(?object $user): ?User
    {
        if ($user === null) {
            return null;
        }

        $data = get_object_vars($user);

        return new User(
            (int) ($data['id'] ?? 0),
            (int) ($data['space_id'] ?? 0),
            (string) ($data['type'] ?? ''),
            (string) ($data['first_name'] ?? ''),
            (string) ($data['last_name'] ?? ''),
            (string) ($data['email'] ?? ''),
            (bool) ($data['email_verified'] ?? false),
            isset($data['timezone']) ? (string) $data['timezone'] : null,
            (bool) ($data['blocked'] ?? false),
        );
    }
}
