<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language\Ast\Stmt;

use YTassy\Tycms\CoreExts\Automation\Language\Ast\Expr\Expression;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;

final readonly class AssignmentStatement extends Statement
{
    public function __construct(
        public string $variable,
        public Expression $value,
        SourceSpan $span,
        /** `.=` : concatène la valeur courante et la nouvelle expression. */
        public bool $append = false,
    ) {
        parent::__construct($span);
    }
}
