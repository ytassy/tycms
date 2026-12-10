<?php

namespace YTassy\Tycms\CoreExts\Core\Views\Admin;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\RiaView;

class AdminView extends RiaView
{
    public function __construct(BaseApplicationItem $app, bool $canEditExtensions)
    {
        parent::__construct(
            $app,
            'administrator/index',
            ['canEditExtensions' => $canEditExtensions], false, false
        );
    }

}
