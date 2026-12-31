<?php

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page;


/** Seules les extensions proposant des composants participent à cet enregistrement. */
interface IPageComponentProvider
{
    public function coreOnRegisterPageComponents(PageComponentCatalog $registry): void;
}
