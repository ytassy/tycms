<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Mail;

/**
 * Messages de sécurité des comptes : code MFA, activation d'adresse e-mail,
 * confirmation de changement d'adresse et avis.
 *
 * Ils réutilisent le canal SMTP réservé à ROOT de l'espace principal, jamais le
 * SMTP administrable du Space. Le contenu reste dans des modèles `rootOnly`.
 */
class MfaMailHelper extends PasswordResetMailHelper
{
    public const TEMPLATE_MFA_CODE = 'plg_core__mfa_code';
    public const TEMPLATE_EMAIL_VERIFICATION = 'plg_core__email_verification';
    public const TEMPLATE_EMAIL_CHANGE = 'plg_core__email_change_confirm';
    public const TEMPLATE_SECURITY_NOTICE = 'plg_core__security_notice';

    public function emailMfaAvailable(int $spaceId): bool
    {
        return in_array($this->params($spaceId)['mfa_email_enabled'] ?? false, [true, 1, '1'], true)
            && $this->enabledChannel($spaceId) !== null;
    }

    public function securityChannelAvailable(int $spaceId): bool
    {
        return $this->enabledChannel($spaceId) !== null;
    }

    /** URL absolue construite sur le domaine du canal ROOT, jamais sur Host. */
    public function securityUrl(int $spaceId, string $path): string
    {
        $channel = $this->enabledChannel($spaceId);
        if ($channel === null) {
            return '';
        }

        return $this->siteUrlForMainHost((string) $channel['main_host']) . $path;
    }

    public function sendMfaCode(
        int $spaceId,
        string $recipient,
        string $code,
        int $expiryMinutes,
        ?string $locale = null,
    ): bool {
        if (!$this->emailMfaAvailable($spaceId)) {
            return false;
        }

        $channel = $this->enabledChannel($spaceId);
        if ($channel === null) {
            return false;
        }

        $locale ??= $this->coreSpaceLanguageHelper->getDefaultLocale($spaceId);
        $message = $this->coreEmailTemplateHelper->prepare(self::TEMPLATE_MFA_CODE, $spaceId, $locale, [
            'code' => $code,
            'expiry_minutes' => (string) $expiryMinutes,
            'space_title' => $this->spaceTitle($spaceId),
        ]);

        return $this->sendHtmlWithParams($recipient, $message['subject'], $message['bodyHtml'], $channel, logContext: [
            'space_id' => $spaceId,
            'kind' => MailLogHelper::KIND_TEMPLATE,
            'template_key' => self::TEMPLATE_MFA_CODE,
            'locale' => $message['locale'],
            'secrets' => [$code],
        ]);
    }

    public function sendEmailVerification(
        int $spaceId,
        string $recipient,
        string $url,
        ?string $locale = null,
    ): bool {
        return $this->sendLinkTemplate(
            self::TEMPLATE_EMAIL_VERIFICATION,
            'verify_url',
            $spaceId,
            $recipient,
            $url,
            $locale,
        );
    }

    public function sendEmailChangeConfirmation(
        int $spaceId,
        string $recipient,
        string $url,
        ?string $locale = null,
    ): bool {
        return $this->sendLinkTemplate(
            self::TEMPLATE_EMAIL_CHANGE,
            'confirm_url',
            $spaceId,
            $recipient,
            $url,
            $locale,
        );
    }

    public function sendSecurityNotice(
        int $spaceId,
        string $recipient,
        string $title,
        string $body,
        ?string $locale = null,
    ): bool {
        $channel = $this->enabledChannel($spaceId);
        if ($channel === null) {
            return false;
        }

        $locale ??= $this->coreSpaceLanguageHelper->getDefaultLocale($spaceId);
        $message = $this->coreEmailTemplateHelper->prepare(self::TEMPLATE_SECURITY_NOTICE, $spaceId, $locale, [
            'title' => $title,
            'body' => $body,
            'space_title' => $this->spaceTitle($spaceId),
        ]);

        return $this->sendHtmlWithParams($recipient, $message['subject'], $message['bodyHtml'], $channel, logContext: [
            'space_id' => $spaceId,
            'kind' => MailLogHelper::KIND_TEMPLATE,
            'template_key' => self::TEMPLATE_SECURITY_NOTICE,
            'locale' => $message['locale'],
        ]);
    }

    private function sendLinkTemplate(
        string $templateKey,
        string $urlVariable,
        int $spaceId,
        string $recipient,
        string $url,
        ?string $locale,
    ): bool {
        $channel = $this->enabledChannel($spaceId);
        if ($channel === null) {
            return false;
        }

        $locale ??= $this->coreSpaceLanguageHelper->getDefaultLocale($spaceId);
        $message = $this->coreEmailTemplateHelper->prepare($templateKey, $spaceId, $locale, [
            $urlVariable => $url,
            'space_title' => $this->spaceTitle($spaceId),
        ]);

        // Le lien contient un jeton : le masquer aussi dans le journal des mails.
        return $this->sendHtmlWithParams($recipient, $message['subject'], $message['bodyHtml'], $channel, logContext: [
            'space_id' => $spaceId,
            'kind' => MailLogHelper::KIND_TEMPLATE,
            'template_key' => $templateKey,
            'locale' => $message['locale'],
            'secrets' => [$url],
        ]);
    }

    /** @return array<string,mixed> */
    private function params(int $spaceId): array
    {
        $configuration = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId])['plg_core'][$spaceId] ?? null;
        $params = $configuration?->params;

        return is_object($params) ? (array) $params : (is_array($params) ? $params : []);
    }

    private function spaceTitle(int $spaceId): string
    {
        return (string) ($this->coreSpaceHelper->getSpace($spaceId)?->title ?? '');
    }
}
