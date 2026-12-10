<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Notification;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Limitation de débit des écritures personnelles de notification.
 *
 * Les tests de canal et les enregistrements de préférences sont bornés par
 * fenêtre glissante. Le compteur vit dans la session authentifiée, sous une clé
 * liée au compte : il ne persiste pas de données personnelles en base et ne
 * nécessite pas de table supplémentaire.
 *
 * Cette limite ralentit une boucle involontaire ou un abus modeste. Elle ne
 * remplace ni le CSRF, ni l'authentification, ni la validation métier ; une
 * nouvelle session repart d'un compteur vide.
 */
final class NotificationRateLimitHelper extends BaseHelper
{
    public const ACTION_WRITE = 'preferences_write';
    public const ACTION_TEST = 'channel_test';

    /** Fenêtres exprimées en secondes. */
    private const LIMITS = [
        self::ACTION_WRITE => ['max' => 30, 'window' => 60],
        self::ACTION_TEST => ['max' => 5, 'window' => 300],
    ];

    /**
     * Refuse l'action au-delà de la fenêtre autorisée.
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    public function assertAllowed(int $userId, string $action): void
    {
        if ($userId <= 0 || !isset(self::LIMITS[$action])) {
            return;
        }

        $limit = self::LIMITS[$action];
        $key = 'notification_rate_' . $action . '_' . $userId;
        $now = time();
        $history = $this->session->get($key, []);

        if (!is_array($history)) {
            $history = [];
        }

        // Ne conserver que la fenêtre courante : la session ne grossit pas.
        $history = array_values(array_filter(
            $history,
            static fn (mixed $timestamp): bool => is_int($timestamp) && $timestamp > $now - $limit['window'],
        ));

        if (count($history) >= $limit['max']) {
            $retryAfter = max(1, $limit['window'] - ($now - min($history)));

            ExceptionResponse::throwWarning(sprintf(
                'Trop de demandes de notification. Réessayez dans %d seconde(s).',
                $retryAfter,
            ));
        }

        $history[] = $now;
        $this->session->set($key, $history);
    }
}
