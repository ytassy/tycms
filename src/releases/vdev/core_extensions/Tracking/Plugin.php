<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking;

use Override;
use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Cron\CronTick;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Cron\ICronProvider;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\IExtensionEvents;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Menu\MenuItemDef;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageComponentCatalog;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\IPageComponentProvider;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\IPageScriptProvider;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Cron\TraitCronProvider;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetDefinition;
use YTassy\Tycms\CoreExts\DataViz\Dataset\IDatasetProvider;
use YTassy\Tycms\CoreExts\Tracking\Controller\TrackingAdminController;
use YTassy\Tycms\CoreExts\Tracking\Controller\TrackingEventController;
use YTassy\Tycms\CoreExts\Tracking\Controller\TrackingPublicController;
use YTassy\Tycms\CoreExts\Tracking\Datasets\TrackingDatasets;
use YTassy\Tycms\CoreExts\Tracking\Migration\Mig_1_0_0;
use YTassy\Tycms\CoreExts\Tracking\Migration\Mig_1_0_1;
use YTassy\Tycms\CoreExts\Tracking\PageComponents\OptOutButton;
use YTassy\Tycms\CoreExts\Tracking\Script\TrackingScriptTag;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;
use YTassy\Tycms\Exceptions\AccessDeniedException;
use YTassy\Tycms\Extensions\BasePlugin;
use YTassy\Tycms\Extensions\ExtensionRuntimeContext;
use YTassy\Tycms\Lib\Forms\Form;
use YTassy\Tycms\Routing\Route;

/**
 * Extension Core du suivi d'audience.
 *
 * Elle collecte les pages vues, calcule un score de pertinence et maintient le
 * fichier GeoLite2. Elle expose ses datasets à l’extension de visualisation
 * Dataviz, sans fournir elle-même d’écran de visualisation.
 * Une erreur de collecte ne doit jamais interrompre la réponse publique.
 */
final class Plugin extends BasePlugin implements IExtensionEvents, IPageComponentProvider, IPageScriptProvider, ICronProvider, IDatasetProvider
{
    public function getUnavailabilityReason(ExtensionRuntimeContext $context): ?string
    {
        return null;
    }

    use TraitCronProvider;
    use TraitTrackingHelpers;

    public function getName(): string
    {
        return 'Suivi d’audience';
    }

    public function getDescription(): string
    {
        return 'Collecte des visites, score de pertinence et mise à jour de GeoLite2.';
    }

    public function getIconClass(): string
    {
        return 'fa-solid fa-chart-line';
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

    public function getControllers(): array
    {
        return [
            new TrackingAdminController($this),
            new TrackingEventController($this),
            new TrackingPublicController($this),
        ];
    }

    public function coreOnRegisterAclPermissions(): BasePermissions
    {
        return new Permissions($this);
    }

    /** @return array<MenuItemDef> */
    public function coreOnRegisterMenuTypes(): array
    {
        return [];
    }

    public function coreLanguageCatalogFiles(): array
    {
        return [];
    }

    /**
     * Datasets d’audience exposés à Dataviz.
     *
     * Le contrat `IDatasetProvider` vient de Dataviz. Si l’extension est
     * désactivée, la classe reste autoloadable mais aucun registre ne collecte
     * ces définitions : Tracking continue de fonctionner seul.
     *
     * @return list<DatasetDefinition>
     */
    public function datavizDatasets(): array
    {
        return TrackingDatasets::definitions();
    }

    public function coreRegisterConfigForm(): Form
    {
        return ConfigurationForm::build($this);
    }

    /** Vue propre à l'extension : le panneau de mise à jour GeoLite2. */
    #[Override]
    public function getConfigViewComponentName(): string
    {
        return 'tracking/config';
    }

    /**
     * La clé et le compte MaxMind appartiennent au Space racine et à ROOT.
     *
     * @return list<string>
     */
    #[Override]
    public function getConfigHiddenSections(int $spaceId): array
    {
        return $this->trackingConfigHelper->canManageMaxMind($spaceId) ? [] : ['maxmind'];
    }

    /**
     * Refuser un champ MaxMind soumis par un compte qui ne peut pas le gérer.
     *
     * Le masquage côté formulaire ne protège pas l'API : cette vérification est
     * faite avant la validation et l'écriture.
     */
    #[Override]
    public function assertConfigSubmissionAllowed(int $spaceId, object $params): void
    {
        if ($this->trackingConfigHelper->canManageMaxMind($spaceId)) {
            return;
        }

        foreach (Configuration::MAXMIND_FIELDS as $field) {
            if (property_exists($params, $field)) {
                throw new AccessDeniedException();
            }
        }
    }

    /** @param array<string, mixed> $params */
    #[Override]
    public function prepareConfigForStorage(int $spaceId, array $params): array
    {
        return $this->trackingConfigHelper->prepareForStorage($spaceId, $params);
    }

    /** @param array<string, mixed> $params */
    #[Override]
    public function prepareConfigForEditor(int $spaceId, array $params): array
    {
        return $this->trackingConfigHelper->prepareForEditor($spaceId, $params);
    }

    /**
     * Collecte d'une page publique.
     *
     * Le collecteur absorbe ses propres erreurs : une panne de stockage ne
     * doit jamais empêcher l'affichage de la page.
     */
    public function onAfterResolveRoute(Route $route): void
    {
        $this->trackingCollector->collect($route);
    }

    /** Balise du script de mesure pour la page publique courante. */
    public function corePageScriptTags(): string
    {
        $context = $this->trackingCollector->getPageScriptContext();

        return $context === null ? '' : TrackingScriptTag::render($context);
    }

    public function coreOnRegisterPageComponents(PageComponentCatalog $registry): void
    {
        $registry->withOwner('plg_tracking', static function () use ($registry): void {
            $registry->register(OptOutButton::class);
        });
    }

    /**
     * Purge et mise à jour GeoLite2 une fois par heure.
     *
     * Les deux traitements sont isolés : un échec de l'un ne bloque pas
     * l'autre, et le dispatcher CRON journalise déjà les exceptions qui
     * remontent. Ici, les erreurs attendues sont transformées en bilan.
     *
     * @return array<string, mixed>
     */
    public function onCronHour(CronTick $tick): array
    {
        $retention = [];

        try {
            $retention = $this->trackingRetention->run();
        } catch (Throwable $exception) {
            $this->logError(
                'La purge du suivi d’audience a échoué.',
                ['reason' => $exception::class],
                'TRACKING_CRON_FAILED',
                'tracking',
            );
            $retention = ['ok' => false];
        }

        $maxmind = [];

        try {
            $maxmind = $this->trackingMaxMindUpdater->updateIfDue();
        } catch (Throwable $exception) {
            $this->logError(
                'La mise à jour GeoLite2 du CRON a échoué.',
                ['reason' => $exception::class],
                'TRACKING_CRON_FAILED',
                'tracking',
            );
            $maxmind = ['ok' => false];
        }

        return [
            'retention' => $retention,
            'maxmind' => $maxmind,
        ];
    }
}
