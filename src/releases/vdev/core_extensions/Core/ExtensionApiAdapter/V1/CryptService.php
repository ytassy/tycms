<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Crypt;
use YTassy\Tycms\CoreExts\Core\Helper\Crypt\CryptHelper;

final class CryptService extends BaseApplicationItem implements Crypt
{
    public function encrypt(string $plainText, string $purpose = 'generic:v1', ?string $password = null): string
    {
        return $this->getSharedExtensionsClass(CryptHelper::class)->encrypt($plainText, $purpose, $password);
    }

    public function decrypt(string $encrypted, string $purpose = 'generic:v1', ?string $password = null): string
    {
        return $this->getSharedExtensionsClass(CryptHelper::class)->decrypt($encrypted, $purpose, $password);
    }
}
