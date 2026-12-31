<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification;

use Throwable;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\IEventListener;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;

/**
 * Enfile le fan-out des notifications d’un événement.
 *
 * L’écouteur est critique et s’exécute dans la transaction métier : la ligne de
 * job de fan-out appartient à la même transaction que le journal. Un échec
 * d’enfilement annule donc le métier, comme une écriture de journal manquée.
 *
 * Les notifications elles-mêmes sont créées après le commit par le job : un
 * échec du fan-out ne remonte pas au métier.
 */
final class NotificationFanoutListener extends BaseApplicationItem implements IEventListener
{
    use TraitAllHelpers;

    public function handle(Event $event): void
    {
        $definition = $event->definition;

        // Un événement non notifiable reste dispatché aux autres écouteurs.
        if (!$definition->notifiable) {
            return;
        }

        // La définition notifiable exige `log = true` ; un identifiant absent
        // signale un écouteur de journal désactivé ou en échec.
        if ($event->logId === null || $event->recipientUserIds === []) {
            return;
        }

        $maxRecipients = $this->coreEventEmitter->maxRecipients();

        // Au-dessus du plafond, aucune notification n’est générée : la règle
        // interdit une audience partiellement notifiée.
        if (count($event->recipientUserIds) > $maxRecipients) {
            $this->logWarning(
                'Audience de notification au-dessus du plafond : aucune notification générée.',
                [
                    'space_id' => $event->spaceId,
                    'event_type' => $event->type,
                    'recipients' => count($event->recipientUserIds),
                    'max' => $maxRecipients,
                ],
                'NOTIFICATION_AUDIENCE_TOO_LARGE',
                'notification',
            );

            return;
        }

        try {
            $this->coreJobQueue->enqueue(NotificationFanoutJobHandler::create($event));
        } catch (Throwable $exception) {
            // Le runner journalise déjà l’exception qui annule le métier ;
            // le code stable ajoute seulement le contexte utile.
            $this->logError(
                'Enfilement du fan-out de notifications impossible.',
                ['space_id' => $event->spaceId, 'event_type' => $event->type],
                'NOTIFICATION_FANOUT_ENQUEUE_FAILED',
                'notification',
            );

            throw $exception;
        }
    }
}
