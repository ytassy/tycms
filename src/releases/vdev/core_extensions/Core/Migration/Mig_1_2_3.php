<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Version d'autorisation du compte, pour invalider une session MFA en attente
 * lorsqu'un événement de sécurité du compte se produit.
 *
 * Un changement de mot de passe, une réinitialisation, un blocage ou un reset
 * MFA incrémente ce compteur. La session intermédiaire conserve la version au
 * moment de sa création et refuse de terminer si elle ne correspond plus.
 */
final class Mig_1_2_3 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->execute(
            'ALTER TABLE `users` ADD COLUMN `auth_version` int unsigned NOT NULL DEFAULT 1 AFTER `email_verified`'
        );

        return ['columns' => ['users.auth_version']];
    }
}
