<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Sms;

/** Contrat interne d'un fournisseur SMS. */
interface SmsProvider
{
    /**
     * Envoie un message et renvoie true si le fournisseur a accepté l'envoi.
     *
     * Une erreur de transport ou de configuration lève une SmsProviderException
     * portant un code stable et, si connu, le statut HTTP et le statut applicatif
     * du fournisseur, sans numéro, secret ni réponse distante.
     *
     * @param array<string,mixed> $configuration
     */
    public function send(string $recipient, string $message, array $configuration): bool;
}
