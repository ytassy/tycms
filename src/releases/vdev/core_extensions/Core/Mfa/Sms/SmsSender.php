<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Sms;

use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;

/**
 * Sélection du fournisseur SMS configuré par ROOT pour un espace principal.
 *
 * Le workflow MFA ne connaît ni cURL ni les identifiants : il demande seulement
 * si un transport est disponible et délègue l'envoi. Les échecs sont journalisés
 * sans numéro, sans code et sans réponse distante.
 */
class SmsSender extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    public function available(int $spaceId): bool
    {
        try {
            return $this->configuration($spaceId) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    public function send(int $spaceId, string $recipient, string $message): bool
    {
        try {
            $configuration = $this->configuration($spaceId);
            if ($configuration === null) {
                return false;
            }

            $provider = $this->providerFor($configuration['provider'], $configuration);
            $sent = $provider->send($recipient, $message, $configuration);
            if (!$sent) {
                $this->logWarning('Le fournisseur SMS a refusé l’envoi.', [
                    'space_id' => $spaceId,
                    'provider' => $configuration['provider'],
                ], 'MFA_SMS_NOT_SENT', 'mfa');
            }

            return $sent;
        } catch (SmsProviderException $error) {
            // Statut HTTP, fournisseur et statut applicatif aident au diagnostic,
            // sans numéro, code, jeton ni corps de réponse.
            $this->logWarning('L’envoi du code MFA par SMS a échoué.', [
                'space_id' => $spaceId,
                'provider' => $configuration['provider'] ?? null,
                'reason' => $error->reason,
                'http_status' => $error->httpStatus,
                'sms_status' => $error->providerStatus,
            ], 'MFA_SMS_SEND_FAILED', 'mfa');

            return false;
        } catch (Throwable $error) {
            // Le message des adaptateurs est un code stable, jamais une réponse brute.
            $this->logWarning('L’envoi du code MFA par SMS a échoué.', [
                'space_id' => $spaceId,
                'reason' => $this->safeReason($error),
            ], 'MFA_SMS_SEND_FAILED', 'mfa');

            return false;
        }
    }

    /** Ne journaliser qu'un code d'adaptateur stable, jamais un message brut. */
    private function safeReason(Throwable $error): string
    {
        $message = (string) $error->getMessage();

        return preg_match('/\A[A-Z][A-Z0-9_-]{1,80}\z/D', $message) === 1
            ? $message
            : 'SMS_UNKNOWN_ERROR';
    }

    /** @return array<string,mixed>|null */
    private function configuration(int $spaceId): ?array
    {
        $params = $this->extensionParams($spaceId);
        if (!in_array($params['mfa_sms_enabled'] ?? false, [true, 1, '1'], true)) {
            return null;
        }

        $provider = (string) ($params['mfa_sms_provider'] ?? '');
        $sender = trim((string) ($params['mfa_sms_sender'] ?? ''));

        if ($provider === 'smsfactor') {
            $token = $this->decrypt(
                (string) ($params['mfa_sms_factor_token'] ?? ''),
                (int) ($params['mfa_sms_factor_token_key_version'] ?? 0),
                'mfa-sms-factor:v1',
            );
            if ($token === '') {
                return null;
            }

            return ['provider' => 'smsfactor', 'token' => $token, 'sender' => $sender];
        }

        if ($provider === 'ovh') {
            $secret = $this->decrypt(
                (string) ($params['mfa_sms_ovh_application_secret'] ?? ''),
                (int) ($params['mfa_sms_ovh_application_secret_key_version'] ?? 0),
                'mfa-sms-ovh:v1',
            );
            $consumerKey = $this->decrypt(
                (string) ($params['mfa_sms_ovh_consumer_key'] ?? ''),
                (int) ($params['mfa_sms_ovh_consumer_key_key_version'] ?? 0),
                'mfa-sms-ovh:v1',
            );
            if ($secret === '' || $consumerKey === '') {
                return null;
            }

            return [
                'provider' => 'ovh',
                'endpoint' => (string) ($params['mfa_sms_ovh_endpoint'] ?? 'eu'),
                'application_key' => (string) ($params['mfa_sms_ovh_application_key'] ?? ''),
                'application_secret' => $secret,
                'consumer_key' => $consumerKey,
                'service' => (string) ($params['mfa_sms_ovh_service'] ?? ''),
                'sender' => $sender,
            ];
        }

        return null;
    }

    /** @return array<string,mixed> */
    private function extensionParams(int $spaceId): array
    {
        $configuration = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId])['plg_core'][$spaceId] ?? null;
        if ($configuration === null) {
            return [];
        }

        $params = $configuration->params;

        return is_object($params) ? (array) $params : (is_array($params) ? $params : []);
    }

    private function decrypt(string $encrypted, int $keyVersion, string $purpose): string
    {
        if ($keyVersion !== 1 || $encrypted === '') {
            return '';
        }

        return $this->coreCryptHelper->decrypt($encrypted, $purpose);
    }

    /** @param array<string,mixed> $configuration */
    protected function providerFor(string $provider, array $configuration): SmsProvider
    {
        $client = new SmsHttpClient();

        return $provider === 'ovh'
            ? new OvhSmsProvider($client)
            : new SmsFactorProvider($client);
    }
}
