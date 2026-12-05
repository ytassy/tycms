<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Helper;

use InvalidArgumentException;
use RuntimeException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;
use YTassy\Tycms\CoreExts\Tracking\Configuration;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;

/**
 * Lecture et préparation de la configuration du suivi.
 *
 * La configuration est stockée par Space dans la table `config`. Le helper
 * normalise les valeurs métier, chiffre la clé MaxMind et retire toujours le
 * secret des valeurs envoyées au navigateur.
 */
final class TrackingConfigHelper extends BaseHelper
{
    use TraitCoreAdditionalHelpers;
    use TraitTrackingHelpers;

    /** @var array<int, array<string, mixed>> */
    private array $cache = [];

    /**
     * Configuration normalisée d'un Space.
     *
     * @return array<string, mixed>
     */
    public function configuration(int $spaceId): array
    {
        if (!isset($this->cache[$spaceId])) {
            $this->cache[$spaceId] = Configuration::normalize($this->rawParams($spaceId));
        }

        return $this->cache[$spaceId];
    }

    /**
     * Valeurs brutes enregistrées, sans interprétation.
     *
     * @return array<string, mixed>
     */
    public function rawParams(int $spaceId): array
    {
        $configs = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId]);
        $config = $configs['plg_tracking'][$spaceId] ?? null;
        $params = $config?->params ?? [];

        if (is_string($params)) {
            $decoded = json_decode($params, true);
            $params = is_array($decoded) ? $decoded : [];
        }

        $normalized = $this->normalizeJsonValue($params);

        return is_array($normalized) ? $normalized : [];
    }

    /**
     * Le champ JSON de la table `config` est décodé en objets par l'ORM.
     * La configuration métier attend des tableaux à tous les niveaux.
     */
    private function normalizeJsonValue(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = get_object_vars($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        $result = [];
        foreach ($value as $key => $item) {
            $result[$key] = $this->normalizeJsonValue($item);
        }

        return $result;
    }

    /**
     * Prépare les valeurs avant l'écriture en base.
     *
     * Un utilisateur qui ne peut pas gérer MaxMind conserve les champs
     * existants : enregistrer les autres réglages ne doit jamais effacer la
     * clé d'installation. Une clé vide conserve la clé déjà chiffrée.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function prepareForStorage(int $spaceId, array $params): array
    {
        $existing = $this->rawParams($spaceId);

        try {
            $configuration = Configuration::normalize($params);
        } catch (InvalidArgumentException $exception) {
            // Le WF des extensions transforme les RuntimeException en message
            // de formulaire ; conserver un type catchable par cette couche.
            throw new RuntimeException($exception->getMessage(), 0, $exception);
        }

        // Ne jamais activer la collecte avant que la migration ait créé les
        // tables : le hook public ne doit pas accumuler des erreurs SQL.
        if ((bool) $configuration['enabled'] && !$this->trackingSchema->tablesExist()) {
            throw new RuntimeException('Les tables du suivi ne sont pas encore créées. Lancez les migrations de l’extension avant de l’activer.');
        }

        if (!$this->canManageMaxMind($spaceId)) {
            foreach (Configuration::MAXMIND_FIELDS as $field) {
                if (array_key_exists($field, $existing)) {
                    $configuration[$field] = $existing[$field];
                } else {
                    unset($configuration[$field]);
                }
            }

            $this->forget($spaceId);

            return $configuration;
        }

        $submitted = trim((string) ($configuration['maxmind_license_key'] ?? ''));
        $stored = trim((string) ($existing['maxmind_license_key'] ?? ''));

        if ($submitted !== '') {
            // Une valeur déjà chiffrée n'est jamais rechiffrée : un script
            // d'administration peut renvoyer l'objet complet sans le corrompre.
            $configuration['maxmind_license_key'] = str_starts_with($submitted, 'tycmscrypt:v1:')
                ? $submitted
                : $this->coreCryptHelper->encrypt(
                    $submitted,
                    Configuration::MAXMIND_LICENSE_PURPOSE,
                );
        } elseif ($stored !== '') {
            // Une ancienne valeur en clair est chiffrée au premier passage.
            $configuration['maxmind_license_key'] = str_starts_with($stored, 'tycmscrypt:v1:')
                ? $stored
                : $this->coreCryptHelper->encrypt($stored, Configuration::MAXMIND_LICENSE_PURPOSE);
        } else {
            $configuration['maxmind_license_key'] = '';
        }

        $this->forget($spaceId);

        return $configuration;
    }

    /**
     * Valeurs envoyées à l'éditeur, avec les listes sous forme de texte.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function prepareForEditor(int $spaceId, array $params): array
    {
        $editor = Configuration::toEditor($params);

        if (!$this->canManageMaxMind($spaceId)) {
            foreach (Configuration::MAXMIND_FIELDS as $field) {
                unset($editor[$field]);
            }
        }

        return $editor;
    }

    /** Seul ROOT, sur le Space racine, gère la clé d'installation MaxMind. */
    public function canManageMaxMind(int $spaceId): bool
    {
        return $spaceId === Configuration::ROOT_SPACE_ID && $this->coreAclHelper->isRoot();
    }

    /** Oublier une configuration après un enregistrement dans la même requête. */
    public function forget(int $spaceId): void
    {
        unset($this->cache[$spaceId]);
    }
}
