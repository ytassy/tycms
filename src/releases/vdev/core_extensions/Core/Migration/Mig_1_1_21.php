<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Retrait de l'ancienne permission globale d'édition des extensions.
 *
 * La configuration d'une extension est désormais réservée à ROOT par défaut,
 * et chaque extension déclare ses propres permissions si elle délègue cette
 * édition. Les rôles qui portaient encore l'ancien droit le perdent ; la
 * suppression est idempotente pour une base déjà nettoyée.
 *
 * Le nom de la permission est figé ici, car elle n'existe plus dans le
 * catalogue : une migration ne doit pas dépendre d'une constante supprimée.
 */
final class Mig_1_1_21 extends BaseMigrationVersion
{
    private const LEGACY_PERMISSION = 'plg_core__EXTENSION_EDIT';

    #[Override]
    public function run(): array
    {
        [$extension, $name] = explode('__', self::LEGACY_PERMISSION, 2);

        $deleted = $this->db->execute(
            'DELETE FROM acl_permissions WHERE extension = % AND name = %',
            [$extension, $name],
        );

        return [
            'permissions' => [self::LEGACY_PERMISSION],
            'deleted' => $deleted,
        ];
    }
}
