<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language\Ast\Expr;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;

final readonly class Index extends Expression
{
    public function __construct(
        public Expression $target,
        public Expression $index,
        SourceSpan $span,
    ) {
        parent::__construct($span);
    }
}
