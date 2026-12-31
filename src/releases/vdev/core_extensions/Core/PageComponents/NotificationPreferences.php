<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\PageComponents;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;

/**
 * Composant de page des préférences de notification.
 *
 * Il est distinct de « Mon compte » : l'éditeur l'insère dans une page, et le
 * composant public charge la matrice par l'API personnelle. Aucune donnée
 * personnelle n'est incluse dans le HTML ni dans les props publiques : seul le
 * fait que la session soit ouverte est transmis.
 */
final class NotificationPreferences extends CorePageComponent
{
    public static function getId(): string
    {
        return 'core.notification-preferences';
    }

    public static function getLabel(): string
    {
        return 'Préférences de notifications';
    }

    public static function getCategory(): string
    {
        return 'Compte';
    }

    public static function getPublicVueComponentName(): string
    {
        return 'core/notification-preferences';
    }

    public function getPublicProps(object $node, PageRenderContext $context): object
    {
        return (object) ['authenticated' => $this->session->getUserId() !== null];
    }

    public function render(object $node, PageRenderContext $context): string
    {
        if ($context->mode === PageRenderMode::PUBLIC) {
            if ($this->session->getUserId() === null) {
                return '<p class="text-body-secondary">'
                    . 'Connectez-vous pour gérer vos préférences de notifications.'
                    . '</p>';
            }

            return '<p role="status">Chargement des préférences de notifications…</p>';
        }

        // Aperçu de l'éditeur : aucun compte, aucune connexion réelle.
        return '<div class="notification-preferences-preview">'
            . '<h3 class="h5">Préférences de notifications</h3>'
            . '<p class="text-body-secondary">Matrice des événements et des canaux, '
            . 'connexions Telegram, Slack et Discord, cases « mes actions » et '
            . '« actions des autres », test d’envoi.</p>'
            . '</div>';
    }
}
