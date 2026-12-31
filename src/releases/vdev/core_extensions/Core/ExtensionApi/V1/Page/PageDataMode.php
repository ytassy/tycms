<?php

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page;

enum PageDataMode: string
{
    case INPUT = 'input';
    case EDITOR = 'editor';
    case RENDER = 'render';
}
