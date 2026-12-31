<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\MaxMind;

use RuntimeException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Tracking\Configuration;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;

/**
 * Réglages MaxMind de l'installation.
 *
 * Le compte et la clé vivent dans la configuration du Space racine. La clé
 * est chiffrée au repos et n'est jamais renvoyée par l'API de statut. Un Space
 * descendant ne porte pas ces réglages.
 */
final class MaxMindSettings extends BaseHelper
{
    use TraitTrackingHelpers;

    /** @return array<string, mixed> */
    public function configuration(): array
    {
        return $this->trackingConfigHelper->configuration(Configuration::ROOT_SPACE_ID);
    }

    public function accountId(): string
    {
        return trim((string) ($this->configuration()['maxmind_account_id'] ?? ''));
    }

    public function hasStoredLicenseKey(): bool
    {
        return trim((string) ($this->configuration()['maxmind_license_key'] ?? '')) !== '';
    }

    public function isConfigured(): bool
    {
        return $this->accountId() !== '' && $this->hasStoredLicenseKey();
    }

    public function autoUpdate(): bool
    {
        return (bool) ($this->configuration()['maxmind_auto_update'] ?? true);
    }

    public function intervalDays(): int
    {
        return max(1, (int) ($this->configuration()['maxmind_update_interval_days'] ?? 7));
    }

    /**
     * Clé de licence en clair, uniquement pour le téléchargement.
     *
     * @throws RuntimeException Clé absente ou illisible.
     */
    public function licenseKey(): string
    {
        $stored = trim((string) ($this->configuration()['maxmind_license_key'] ?? ''));
        if ($stored === '') {
            throw new RuntimeException('Aucune clé de licence MaxMind n’est enregistrée.');
        }

        // Une ancienne valeur en clair reste lisible ; elle sera chiffrée à la
        // prochaine sauvegarde de la configuration.
        if (!str_starts_with($stored, 'tycmscrypt:v1:')) {
            return $stored;
        }

        try {
            return $this->coreServices->crypt()->decrypt($stored, Configuration::MAXMIND_LICENSE_PURPOSE);
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                'La clé MaxMind enregistrée ne peut pas être déchiffrée. Enregistrez-la à nouveau.',
                0,
                $exception,
            );
        }
    }
}
