<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Extension\Api;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\ShortCodeHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Acl;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\ExtensionConfig;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\ExtensionServices;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Languages;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Menus;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Shortcodes;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Spaces;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Users;

/**
 * Implémentation Core de la façade des services d’extension.
 *
 * Cette classe est la racine de composition : elle choisit les helpers
 * concrets derrière les contrats V1. Les extensions ne la reçoivent jamais
 * directement.
 */
final class CoreExtensionServices extends BaseApplicationItem implements ExtensionServices
{
    private ?Acl $aclService = null;

    private ?Spaces $spacesService = null;

    private ?Languages $languagesService = null;

    private ?Menus $menusService = null;

    private ?Users $usersService = null;

    private ?Shortcodes $shortcodesService = null;

    private ?ExtensionConfig $extensionConfigService = null;

    public function acl(): Acl
    {
        return $this->aclService ??= $this->getSharedExtensionsClass(AclHelper::class);
    }

    public function spaces(): Spaces
    {
        return $this->spacesService ??= new SpacesService($this);
    }

    public function languages(): Languages
    {
        return $this->languagesService ??= new LanguagesService($this);
    }

    public function menus(): Menus
    {
        return $this->menusService ??= new MenusService($this);
    }

    public function users(): Users
    {
        return $this->usersService ??= new UsersService($this);
    }

    public function shortcodes(): Shortcodes
    {
        return $this->shortcodesService ??= $this->getSharedExtensionsClass(ShortCodeHelper::class);
    }

    public function extensionConfig(): ExtensionConfig
    {
        return $this->extensionConfigService ??= new ExtensionConfigService($this);
    }
}
