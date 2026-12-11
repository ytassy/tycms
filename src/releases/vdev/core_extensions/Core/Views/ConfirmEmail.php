<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Views;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseView;

/** Confirmation d'un changement d'adresse e-mail. */
final class ConfirmEmail extends BaseView
{
    public function __construct(
        \YTassy\Tycms\BaseApplicationItem $app,
        public readonly string $token,
        public readonly bool $valid,
        public readonly string $csrfToken,
    ) {
        parent::__construct($app, title: 'Confirmation d’adresse e-mail');
    }
}
