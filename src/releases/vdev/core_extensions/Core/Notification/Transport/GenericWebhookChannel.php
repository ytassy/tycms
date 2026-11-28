<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Envoi vers un webhook HTTP générique.
 *
 * L'utilisateur fournit une URL et, pour un POST, un corps de requête. Les deux
 * acceptent les placeholders décrits par `WebhookTemplateRenderer` :
 *
 * - `https://exemple.test/sms?to=33600000000&text=@@TEXT@@`
 * - `{"msg": "@@TEXT@@", "_tel": "+33600000000"}` avec `bodyType = json`
 * - `msg=@@TEXT@@&destinataire=...` avec `bodyType = form`
 *
 * La destination est libre : `WebhookUrlGuard` impose HTTPS et une adresse
 * publique, puis le transport épingle la résolution DNS. Le corps JSON rendu est
 * relu avant l'envoi : un modèle mal formé échoue en `invalid_template` plutôt
 * que d'envoyer une charge utile ambiguë.
 *
 * Les identifiants (jeton d'API, mot de passe dans l'URL) restent dans les
 * champs secrets de la connexion et ne sont jamais journalisés.
 */
final class GenericWebhookChannel implements NotificationChannel
{
    /** Méthodes proposées au formulaire. */
    public const METHODS = ['post', 'get'];

    /** Formes de corps proposées au formulaire. */
    public const BODY_TYPES = ['json', 'form'];

    /** Longueur maximale du modèle de corps, avant rendu. */
    public const MAX_BODY_TEMPLATE_LENGTH = 4000;

    /** Borne de la charge utile rendue, avant envoi. */
    private const MAX_RENDERED_BODY_LENGTH = 20000;

    /**
     * @throws \InvalidArgumentException Modèle inutilisable.
     */
    public function __construct(
        private readonly string $endpointTemplate,
        private readonly string $method,
        private readonly string $bodyType,
        private readonly string $bodyTemplate,
        private readonly string $authorization = '',
    ) {
        if (!in_array($method, self::METHODS, true)) {
            throw new \InvalidArgumentException('Méthode de webhook invalide.');
        }

        if (!in_array($bodyType, self::BODY_TYPES, true)) {
            throw new \InvalidArgumentException('Format de corps de webhook invalide.');
        }

        if (mb_strlen($bodyTemplate) > self::MAX_BODY_TEMPLATE_LENGTH) {
            throw new \InvalidArgumentException('Le modèle de corps du webhook est trop long.');
        }

        if ($method === 'post' && trim($bodyTemplate) === '') {
            throw new \InvalidArgumentException('Un webhook POST exige un modèle de corps.');
        }

        WebhookTemplateRenderer::assertKnownPlaceholders($endpointTemplate, $bodyTemplate);

        if ($authorization !== ''
            && preg_match('/[\x00-\x1f\x7f]/', $authorization) === 1) {
            throw new \InvalidArgumentException('L’en-tête d’autorisation du webhook est invalide.');
        }

        // Valider la forme de l'URL avec une valeur neutre, sans exécuter le
        // rendu réel ni résoudre le DNS.
        WebhookUrlGuard::assertValid(WebhookTemplateRenderer::sample($endpointTemplate));
    }

    public function send(string $title, string $message): void
    {
        $this->sendWithClick($title, $message, null);
    }

    /** Envoi avec le lien interne de la notification, exposé en `@@URL@@`. */
    public function sendWithClick(string $title, string $message, ?string $clickUrl): void
    {
        $values = WebhookTemplateRenderer::values($title, $message, $clickUrl);
        $url = WebhookTemplateRenderer::renderEncoded($this->endpointTemplate, $values);
        $headers = $this->authorization === ''
            ? []
            : ['Authorization' => $this->authorization];

        if ($this->method === 'get') {
            CurlNotificationTransport::request(
                method: 'GET',
                url: $url,
                headers: $headers,
                publicTarget: true,
            );

            return;
        }

        $body = $this->bodyType === 'json'
            ? WebhookTemplateRenderer::renderJson($this->bodyTemplate, $values)
            : WebhookTemplateRenderer::renderEncoded($this->bodyTemplate, $values);

        if (strlen($body) > self::MAX_RENDERED_BODY_LENGTH) {
            throw new NotificationException(failureCode: 'invalid_template');
        }

        // Un corps annoncé JSON doit le rester après substitution : sinon le
        // service distant reçoit une charge utile ambiguë ou tronquée.
        if ($this->bodyType === 'json'
            && json_decode($body) === null
            && json_last_error() !== JSON_ERROR_NONE) {
            throw new NotificationException(failureCode: 'invalid_template');
        }

        CurlNotificationTransport::request(
            method: 'POST',
            url: $url,
            body: $body,
            headers: $headers,
            contentType: $this->bodyType === 'json'
                ? 'application/json'
                : 'application/x-www-form-urlencoded',
            publicTarget: true,
        );
    }
}
