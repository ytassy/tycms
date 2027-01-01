<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageComponentCatalog;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\IPageComponentProvider;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\DataViz\Controller\DataVizAdminController;
use YTassy\Tycms\CoreExts\DataViz\Controller\DataVizPublicController;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetRegistry;
use YTassy\Tycms\CoreExts\DataViz\Dataset\IDatasetProvider;
use YTassy\Tycms\CoreExts\DataViz\Migration\Mig_1_0_0;
use YTassy\Tycms\CoreExts\DataViz\Migration\Mig_1_0_1;
use YTassy\Tycms\CoreExts\DataViz\PageComponents\DashboardPageComponent;
use YTassy\Tycms\Extensions\BasePlugin;
use YTassy\Tycms\Extensions\ExtensionRuntimeContext;

/**
 * Extension Core de visualisation de données.
 *
 * Elle ne fournit aucun dataset elle-même : les extensions métier déclarent
 * les leurs via `IDatasetProvider`. Le registre est complet avant les routes et
 * n’exécute aucune requête métier au chargement.
 */
final class Plugin extends BasePlugin implements IPageComponentProvider
{
    public function getUnavailabilityReason(ExtensionRuntimeContext $context): ?string
    {
        return null;
    }

    private ?DatasetRegistry $datasetRegistry = null;

    public function getName(): string
    {
        return 'Dataviz';
    }

    public function getDescription(): string
    {
        return 'Datasets, graphiques et tableaux de bord.';
    }

    public function getIconClass(): string
    {
        return 'fa-solid fa-chart-column';
    }

    public function getVersion(): string
    {
        // Les extensions Core partagent la version du système.
        return APP_VERSION;
    }

    #[Override]
    protected function _getMigrations(): array
    {
        return [
            '1.0.0' => [Mig_1_0_0::class],
            '1.0.1' => [Mig_1_0_1::class],
        ];
    }

    public function coreOnRegisterAclPermissions(): BasePermissions
    {
        return new Permissions($this);
    }

    public function getControllers(): array
    {
        return [
            new DataVizAdminController($this),
            new DataVizPublicController($this),
        ];
    }

    public function coreRegisterConfigForm(): null
    {
        return null;
    }

    public function coreLanguageCatalogFiles(): array
    {
        return [];
    }

    /** @return array<\YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Menu\MenuItemDef> */
    public function coreOnRegisterMenuTypes(): array
    {
        return [];
    }

    /**
     * Collecte les datasets des extensions chargées.
     *
     * Aucun SQL n’est exécuté ici : seules les définitions sont indexées. Un
     * doublon ou un propriétaire invalide fait échouer le chargement, comme
     * pour les autres registres du Core.
     */
    public function onAfterLoadExtensions(): void
    {
        $this->datasetRegistry = new DatasetRegistry($this);

        foreach ($this->app->getExtensions() as $ownerId => $extension) {
            if ($extension === $this || !$extension instanceof IDatasetProvider) {
                continue;
            }

            $this->datasetRegistry->registerProvider((string) $ownerId, $extension);
        }
    }

    public function coreOnRegisterPageComponents(PageComponentCatalog $registry): void
    {
        $registry->withOwner('plg_dataviz', static function () use ($registry): void {
            $registry->register(DashboardPageComponent::class);
        });
    }

    public function getDatasetRegistry(): ?DatasetRegistry
    {
        return $this->datasetRegistry;
    }
}
