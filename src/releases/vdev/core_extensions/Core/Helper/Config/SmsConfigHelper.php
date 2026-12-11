<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Config;

use RuntimeException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;

/**
 * Protection des identifiants SMS de la configuration ROOT.
 *
 * Les secrets sont chiffrés avec le secret de l'installation et ne sont jamais
 * réaffichés. Un champ vide conserve la valeur existante ; le fournisseur actif
 * est validé avant l'écriture.
 */
final class SmsConfigHelper extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    private const SECRETS = [
        'mfa_sms_factor_token' => 'mfa-sms-factor:v1',
        'mfa_sms_ovh_application_secret' => 'mfa-sms-ovh:v1',
        'mfa_sms_ovh_consumer_key' => 'mfa-sms-ovh:v1',
    ];

    /** @param array<string,mixed> $params @return array<string,mixed> */
    public function prepareForStorage(int $spaceId, array $params): array
    {
        $stored = $this->storedParams($spaceId);

        foreach (self::SECRETS as $field => $purpose) {
            $submitted = trim((string) ($params[$field] ?? ''));
            $versionField = $field . '_key_version';
            if ($submitted !== '') {
                $params[$field] = $this->coreCryptHelper->encrypt($submitted, $purpose);
                $params[$versionField] = 1;
            } else {
                // Un champ vide conserve le secret déjà enregistré.
                $params[$field] = (string) ($stored[$field] ?? '');
                $params[$versionField] = (int) ($stored[$versionField] ?? 0);
            }
        }

        if ($params['mfa_sms_enabled'] ?? false) {
            $provider = (string) ($params['mfa_sms_provider'] ?? '');
            if (!in_array($provider, ['smsfactor', 'ovh'], true)) {
                throw new RuntimeException('Choisissez un fournisseur SMS.');
            }
            if ($provider === 'smsfactor' && (string) ($params['mfa_sms_factor_token'] ?? '') === '') {
                throw new RuntimeException('Renseignez le jeton API SMS Factor.');
            }
            if ($provider === 'ovh') {
                foreach (['mfa_sms_ovh_application_key', 'mfa_sms_ovh_application_secret',
                    'mfa_sms_ovh_consumer_key', 'mfa_sms_ovh_service'] as $field) {
                    if (trim((string) ($params[$field] ?? '')) === '') {
                        throw new RuntimeException('Renseignez les identifiants OVH SMS.');
                    }
                }
            }
        }

        return $params;
    }

    /** @param array<string,mixed> $params @return array<string,mixed> */
    public function configurationForEditor(array $params): array
    {
        foreach (array_keys(self::SECRETS) as $field) {
            unset($params[$field], $params[$field . '_key_version']);
        }

        return $params;
    }

    /** @return array<string,mixed> */
    private function storedParams(int $spaceId): array
    {
        $configuration = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId])['plg_core'][$spaceId] ?? null;
        $params = $configuration?->params;

        return is_object($params) ? (array) $params : (is_array($params) ? $params : []);
    }
}
