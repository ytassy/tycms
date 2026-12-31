<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language\Ast\Stmt;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;

final readonly class ContinueStatement extends Statement
{
    public function __construct(SourceSpan $span)
    {
        parent::__construct($span);
    }
}
