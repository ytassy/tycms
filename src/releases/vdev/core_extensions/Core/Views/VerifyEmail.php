<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Views;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseView;

/** Validation d'une adresse e-mail après inscription. */
final class VerifyEmail extends BaseView
{
    public function __construct(
        \YTassy\Tycms\BaseApplicationItem $app,
        public readonly string $token,
        public readonly bool $valid,
        public readonly string $csrfToken,
    ) {
        parent::__construct($app, title: 'Validation de l’adresse e-mail');
    }
}
