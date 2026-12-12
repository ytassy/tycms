<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Sms;

/**
 * Adaptateur SMS Factor.
 *
 * Le contrat de l'API vient de la documentation fournisseur et du SDK PHP
 * officiel : un envoi unique est décrit comme une campagne à un destinataire.
 * Le jeton reste déchiffré uniquement le temps de l'appel.
 */
final class SmsFactorProvider implements SmsProvider
{
    public const ENDPOINT = 'https://api.smsfactor.com/send';

    /** Statut applicatif d'une campagne acceptée mais en modération. */
    private const STATUS_MODERATION = -8;

    /**
     * Type d'envoi SMS Factor.
     *
     * `alert` est le SMS d'alerte, c'est-à-dire transactionnel (code de
     * connexion) : il n'est pas soumis aux horaires et à la mention STOP du
     * SMS marketing, qui correspond à `marketing`.
     */
    private const PUSHTYPE_TRANSACTIONAL = 'alert';

    /**
     * Statuts applicatifs négatifs traduits en codes stables.
     *
     * -2 (XML), -6 (JSON) et -7 (données) signifient tous « Invalid Request ».
     * Un statut inconnu reste générique : aucune valeur distante n'est copiée.
     */
    private const STATUS_REASONS = [
        -1 => 'SMS_FACTOR_AUTHENTICATION_FAILED',
        -2 => 'SMS_FACTOR_INVALID_REQUEST',
        -3 => 'SMS_FACTOR_INSUFFICIENT_CREDITS',
        -6 => 'SMS_FACTOR_INVALID_REQUEST',
        -7 => 'SMS_FACTOR_INVALID_REQUEST',
        -99 => 'SMS_FACTOR_UNKNOWN',
    ];

    public function __construct(private readonly SmsHttpClient $client)
    {
    }

    public function send(string $recipient, string $message, array $configuration): bool
    {
        $token = trim((string) ($configuration['token'] ?? ''));
        $sender = trim((string) ($configuration['sender'] ?? ''));
        if ($token === '') {
            throw new SmsProviderException('SMS_FACTOR_TOKEN_MISSING');
        }

        // Le message porte le texte, le type de push et l'expéditeur ; les
        // destinataires sont des numéros E.164 sans le « + ».
        $messagePart = ['text' => $message, 'pushtype' => self::PUSHTYPE_TRANSACTIONAL];
        if ($sender !== '') {
            $messagePart['sender'] = $sender;
        }

        $body = json_encode([
            'sms' => [
                'message' => $messagePart,
                'recipients' => ['gsm' => [['value' => ltrim($recipient, '+')]]],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $response = $this->client->request('POST', self::ENDPOINT, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Accept: application/json',
        ], $body);

        $httpStatus = (int) $response['status'];

        // L'API répond souvent 200 avec un statut applicatif négatif, mais un
        // refus HTTP peut porter le même corps : lire le JSON avant le code HTTP.
        $status = self::applicationStatus($response['body']);
        if ($status !== null && $status < 0) {
            // -8 : campagne en modération ; le SMS part, un renvoi créerait un doublon.
            if ($status === self::STATUS_MODERATION) {
                return true;
            }

            throw new SmsProviderException(
                self::STATUS_REASONS[$status] ?? 'SMS_FACTOR_REJECTED',
                $httpStatus,
                $status,
            );
        }

        if ($httpStatus < 200 || $httpStatus >= 300) {
            throw new SmsProviderException('SMS_FACTOR_HTTP_' . $httpStatus, $httpStatus);
        }

        return true;
    }

    /** Statut applicatif du JSON, sans dépendre du code HTTP ni du type exact. */
    private static function applicationStatus(string $body): ?int
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded) || !array_key_exists('status', $decoded)) {
            return null;
        }

        $status = filter_var($decoded['status'], FILTER_VALIDATE_INT);

        return $status === false ? null : $status;
    }
}
