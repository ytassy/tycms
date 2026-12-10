<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationRateLimitHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\CoreExts\Core\Notification\CoreNotificationChannels;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Préférences personnelles de notification.
 *
 * Toutes les opérations visent le compte de la session : aucun identifiant
 * d'utilisateur ne vient du client. Les connexions d'un autre compte ne se
 * lisent ni ne se modifient ; les canaux globaux `ui` et `email` ne se
 * suppriment pas.
 */
final class WFNotificationPreferences extends BaseWF
{
    use TraitAllHelpers;

    /** Matrice des événements et des canaux du compte connecté. */
    public function read(): array
    {
        $userId = $this->requireAccount();

        return $this->coreNotificationPreferenceHelper->matrix($userId);
    }

    /**
     * Enregistre la matrice complète envoyée par l'écran.
     *
     * @param list<object|array<string,mixed>> $rows
     */
    public function savePreferences(array $rows): array
    {
        $userId = $this->requireAccount();

        $this->coreNotificationRateLimitHelper->assertAllowed(
            $userId,
            NotificationRateLimitHelper::ACTION_WRITE,
        );

        $this->coreNotificationPreferenceHelper->save($userId, $rows);

        return $this->coreNotificationPreferenceHelper->matrix($userId);
    }

    /** Crée ou met à jour une connexion Telegram, Slack ou Discord. */
    public function saveConnection(mixed $data): array
    {
        $userId = $this->requireAccount();

        if (!is_object($data) || (!property_exists($data, 'provider') && !property_exists($data, 'id'))) {
            ExceptionResponse::throwWarning('La connexion de notification est invalide.');
        }

        $this->coreNotificationRateLimitHelper->assertAllowed(
            $userId,
            NotificationRateLimitHelper::ACTION_WRITE,
        );

        $connectionId = property_exists($data, 'id') ? (int) $data->id : 0;

        if ($connectionId > 0) {
            $this->coreNotificationConnectionHelper->update($userId, $connectionId, $data);
        } else {
            $this->coreNotificationConnectionHelper->create($userId, $data);
        }

        return $this->coreNotificationPreferenceHelper->matrix($userId);
    }

    public function deleteConnection(int $id): array
    {
        $userId = $this->requireAccount();

        $this->coreNotificationRateLimitHelper->assertAllowed(
            $userId,
            NotificationRateLimitHelper::ACTION_WRITE,
        );

        if (!$this->coreNotificationConnectionHelper->delete($userId, $id)) {
            ExceptionResponse::throwWarning('Cette connexion de notification est introuvable.');
        }

        return $this->coreNotificationPreferenceHelper->matrix($userId);
    }

    /**
     * Envoie un message de test par une connexion du compte.
     *
     * Le test ignore l'état de la connexion et les préférences : il sert à
     * valider un webhook ou un jeton avant de l'activer. L'email global teste
     * l'adresse du compte.
     */
    public function testConnection(int $id): array
    {
        $userId = $this->requireAccount();

        $this->coreNotificationRateLimitHelper->assertAllowed(
            $userId,
            NotificationRateLimitHelper::ACTION_TEST,
        );

        $connection = $this->coreNotificationConnectionHelper->find($id);

        // Un compte ne peut tester que ses propres connexions, ou le canal
        // email global. Le canal interface n'a aucun envoi à tester.
        $owned = $connection !== null
            && ($connection->user_id === null
                ? (string) $connection->provider === CoreNotificationChannels::EMAIL
                : (int) $connection->user_id === $userId);

        if (!$owned) {
            ExceptionResponse::throwWarning('Cette connexion de notification est introuvable.');
        }

        $user = $this->coreUserHelper->getUser($userId);

        if ($user === null) {
            ExceptionResponse::throwWarning('Connectez-vous pour tester une connexion.');
        }

        $result = $this->coreNotificationDeliverySender->send(
            userId: $userId,
            spaceId: (int) $user->space_id,
            provider: (string) $connection->provider,
            channelId: (int) $connection->id,
            title: 'Test de notification',
            body: 'Ce message confirme que ce canal de notification fonctionne.',
            test: true,
        );

        if ($result['status'] === 'failed') {
            $this->logWarning(
                'Le test d’une connexion de notification a échoué.',
                [
                    'user_id' => $userId,
                    'channel' => (string) $connection->provider,
                    'channel_id' => (int) $connection->id,
                    'code' => $result['code'],
                ],
                'NOTIFICATION_DELIVERY_FAILED',
                'notification',
            );
        }

        return $result;
    }

    /** Le compte vient toujours de la session, jamais d'un paramètre. */
    private function requireAccount(): int
    {
        $userId = $this->session->getUserId();

        if ($userId === null || $userId <= 0) {
            ExceptionResponse::throwWarning('Connectez-vous pour gérer vos notifications.');
        }

        $user = $this->coreUserHelper->getUser($userId);

        if ($user === null || (bool) $user->blocked || ($user->type ?? 'user') === 'service') {
            ExceptionResponse::throwWarning('Connectez-vous pour gérer vos notifications.');
        }

        return $userId;
    }
}
