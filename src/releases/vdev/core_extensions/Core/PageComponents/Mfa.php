<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\PageComponents;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;

/**
 * Gestion personnelle de la double authentification.
 *
 * Aucun moyen, secret ou adresse complète n'est inclus dans le HTML. Le
 * composant Vue charge l'état par l'API privée de la session.
 */
final class Mfa extends CorePageComponent
{
    public static function getId(): string { return 'core.mfa'; }

    public static function getLabel(): string { return 'Double authentification (MFA)'; }

    public static function getCategory(): string { return 'Authentification'; }

    public static function getFormVueComponentName(): string { return 'core/mfa'; }

    public static function getPublicVueComponentName(): string { return 'core/mfa'; }

    public static function getDefaultData(): array
    {
        return [
            'readonly' => false,
            'show_totp' => true,
            'show_sms' => true,
            'show_email' => true,
            'show_telegram' => true,
            'show_backup_codes' => true,
        ];
    }

    public static function getPropsSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => array_fill_keys(array_keys(self::getDefaultData()), ['type' => 'boolean']),
        ];
    }

    public function getPublicProps(object $node, PageRenderContext $context): object
    {
        return (object) ['settings' => $node->props, 'authenticated' => $this->session->getUserId() !== null];
    }

    public function render(object $node, PageRenderContext $context): string
    {
        if ($context->mode === PageRenderMode::PUBLIC) {
            if ($this->session->getUserId() === null) {
                return '<p class="text-body-secondary">'
                    . 'Connectez-vous pour gérer votre double authentification.'
                    . '</p>';
            }

            return '<p role="status">Chargement de la double authentification…</p>';
        }

        // Aperçu de l'éditeur : aucun compte réel, aucun secret.
        return '<div class="mfa-preview">'
            . '<h3 class="h5">Double authentification</h3>'
            . '<p class="text-body-secondary">Applications TOTP, numéros SMS, code par e-mail, Telegram et codes de secours.</p>'
            . '<ul class="list-unstyled mb-0">'
            . '<li>Application d’authentification — active</li>'
            . '<li>Numéro SMS — non configuré</li>'
            . '<li>Code par e-mail — actif</li>'
            . '<li>Telegram — non configuré</li>'
            . '<li>8 codes de secours restants</li>'
            . '</ul></div>';
    }
}
