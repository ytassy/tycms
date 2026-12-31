<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification;

/**
 * Envoi d'un message par un canal fourni par une extension.
 *
 * Le handler de livraison reste unique : il résout la classe déclarée par le
 * type de canal, lui passe la configuration et le secret déchiffré de la
 * connexion, puis laisse le handler marquer la livraison. La classe d'envoi ne connaît ni la base,
 * ni les statuts, ni l'identifiant du compte.
 *
 * La classe est instanciée sans argument. Elle doit lever une exception en cas
 * d'échec ; le handler la transforme en livraison `failed` et ne conserve que
 * le code stable, jamais le message distant ni le secret.
 */
interface INotificationSender
{
    /**
     * @param array<string, mixed>  $config  Configuration non secrète de la connexion.
     * @param array<string, string> $secrets Valeurs des champs secrets, déchiffrées.
     *
     * @throws \Throwable
     */
    public function send(string $title, string $message, array $config, array $secrets): void;
}
