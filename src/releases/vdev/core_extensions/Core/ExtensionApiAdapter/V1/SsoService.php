<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Sso;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Sso\LoginProvider;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Helper\SsoProviderHelper;

final class SsoService extends BaseApplicationItem implements Sso
{
    public function getLoginProviders(int $spaceId): array
    {
        $space = $this->getSharedExtensionsClass(SpaceHelper::class)->getSpace($spaceId);
        if ($space === null) {
            return [];
        }

        $providers = [];
        foreach ($this->getSharedExtensionsClass(SsoProviderHelper::class)->getLoginProviders($space) as $provider) {
            $config = json_decode($provider->config, true);
            $endpoint = null;
            if (is_array($config)) {
                $endpoint = ($config['driver'] ?? null) === 'google'
                    ? 'https://accounts.google.com/o/oauth2/v2/auth'
                    : ($config['authorization_endpoint'] ?? null);
            }

            $providers[] = new LoginProvider(
                (int) $provider->id,
                (string) $provider->name,
                (string) $provider->protocol,
                is_string($endpoint) ? $endpoint : null,
            );
        }

        return $providers;
    }
}
