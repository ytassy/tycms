<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Views;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseView;
use YTassy\Tycms\CoreExts\Core\WF\WFMfa;

/** Page technique de vérification ou d'enrôlement MFA. */
final class Mfa extends BaseView
{
    /** @var array<string,mixed> */
    protected array $mfaProps;

    public function __construct(\YTassy\Tycms\BaseApplicationItem $app)
    {
        parent::__construct($app, title: 'Vérification en deux étapes');

        /** @var WFMfa $mfa */
        $mfa = $this->getSharedExtensionsClass(WFMfa::class);
        $this->mfaProps = $mfa->pendingState();
        $this->mfaProps['cancel_url'] = '/auth/api/mfa/cancel';
    }
}
