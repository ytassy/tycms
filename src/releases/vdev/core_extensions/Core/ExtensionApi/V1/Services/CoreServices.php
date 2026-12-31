<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

/** Point d’entrée versionné des services du Core accessibles aux extensions. */
interface CoreServices
{
    public function acl(): Acl;

    public function spaces(): Spaces;

    public function languages(): Languages;

    public function menus(): Menus;

    public function users(): Users;

    public function shortcodes(): Shortcodes;

    public function extensionConfig(): ExtensionConfig;

    public function pages(): Pages;

    public function templates(): Templates;

    public function crypt(): Crypt;

    public function events(): Events;

    public function fonts(): Fonts;

    public function frontend(): Frontend;

    public function sso(): Sso;
}
