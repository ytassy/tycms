<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\ShortCodeHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Acl;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\ExtensionConfig;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\CoreServices;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Crypt;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Events;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Fonts;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Frontend;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Languages;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Menus;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Pages;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Shortcodes;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Spaces;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Sso;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Templates;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Users;

/**
 * Implémentation Core de la façade des services d’extension.
 *
 * Cette classe est la racine de composition : elle choisit les helpers
 * concrets derrière les contrats V1. Les extensions ne la reçoivent jamais
 * directement.
 */
final class CoreExtensionServices extends BaseApplicationItem implements CoreServices
{
    private ?Acl $aclService = null;

    private ?Spaces $spacesService = null;

    private ?Languages $languagesService = null;

    private ?Menus $menusService = null;

    private ?Users $usersService = null;

    private ?Shortcodes $shortcodesService = null;

    private ?ExtensionConfig $extensionConfigService = null;

    private ?Pages $pagesService = null;

    private ?Templates $templatesService = null;

    private ?Crypt $cryptService = null;

    private ?Events $eventsService = null;

    private ?Fonts $fontsService = null;

    private ?Frontend $frontendService = null;

    private ?Sso $ssoService = null;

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

    public function pages(): Pages
    {
        return $this->pagesService ??= new PagesService($this);
    }

    public function templates(): Templates
    {
        return $this->templatesService ??= new TemplatesService($this);
    }

    public function crypt(): Crypt
    {
        return $this->cryptService ??= new CryptService($this);
    }

    public function events(): Events
    {
        return $this->eventsService ??= new EventsService($this);
    }

    public function fonts(): Fonts
    {
        return $this->fontsService ??= new FontsService($this);
    }

    public function frontend(): Frontend
    {
        return $this->frontendService ??= new FrontendService($this);
    }

    public function sso(): Sso
    {
        return $this->ssoService ??= new SsoService($this);
    }
}
