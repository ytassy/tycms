<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language\Ast\Stmt;

use YTassy\Tycms\CoreExts\Automation\Language\Ast\Expr\Expression;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;

final readonly class StopStatement extends Statement
{
    public function __construct(
        public ?Expression $message,
        SourceSpan $span,
    ) {
        parent::__construct($span);
    }
}
