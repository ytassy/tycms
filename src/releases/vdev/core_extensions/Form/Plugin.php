<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Form\Migration\Mig_1_0_0;
use YTassy\Tycms\Extensions\BasePlugin;

/**
 * Extension Core des formulaires destinés aux visiteurs et aux utilisateurs.
 *
 * Elle est indépendante du moteur de formulaires techniques `Lib\Forms\Form` :
 * seules les identités, les états, les relations et les ACL vivent en SQL, le
 * reste du formulaire étant un document JSON versionné.
 */
final class Plugin extends BasePlugin
{
    public function getName(): string
    {
        return 'Formulaires';
    }

    public function getVersion(): string
    {
        // Les extensions Core partagent la version du système.
        return APP_VERSION;
    }

    public function getDescription(): string
    {
        return 'Formulaires utilisateur versionnés, réponses et évaluation.';
    }

    public function getIconClass(): string
    {
        return 'fa-solid fa-clipboard-question';
    }

    #[Override]
    protected function _getMigrations(): array
    {
        return [
            '1.0.0' => [Mig_1_0_0::class],
        ];
    }

    public function coreOnRegisterAclPermissions(): ?BasePermissions
    {
        return new Permissions($this);
    }
}
