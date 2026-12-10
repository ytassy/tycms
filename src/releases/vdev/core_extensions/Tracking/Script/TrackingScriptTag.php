<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Script;

use YTassy\Tycms\Tools\HtmlTools;

/**
 * Balise du script client de suivi.
 *
 * Le script est externe et sans inline : la CSP `script-src 'self'` suffit.
 * Les valeurs dynamiques (clé de session, identifiant de page) sont échappées
 * avant insertion. Aucune donnée utilisateur n'est placée dans le tag.
 */
final class TrackingScriptTag
{
    /**
     * @param array<string, mixed> $context
     */
    public static function render(array $context): string
    {
        $session = is_string($context['session'] ?? null) ? $context['session'] : '';
        $page = (int) ($context['page'] ?? 0);

        if (preg_match('/^[a-f0-9]{64}$/D', $session) !== 1 || $page < 1) {
            return '';
        }

        $scroll = is_string($context['scroll'] ?? null) ? $context['scroll'] : '';
        $scrollValues = [];
        foreach (explode(',', $scroll) as $value) {
            $threshold = (int) trim($value);
            if ($threshold >= 1 && $threshold <= 100) {
                $scrollValues[$threshold] = $threshold;
            }
        }
        $scrollValues = array_values($scrollValues);
        sort($scrollValues, SORT_NUMERIC);

        $respectDnt = array_key_exists('respect_dnt', $context) ? (bool) $context['respect_dnt'] : true;
        $respectGpc = array_key_exists('respect_gpc', $context) ? (bool) $context['respect_gpc'] : true;

        $version = defined('APP_VERSION_STRING') ? (string) APP_VERSION_STRING : 'dev';
        $assets = defined('ASSETS_CORE_PATH') ? ASSETS_CORE_PATH : '/assets_core_vdev';

        // En DEV, la version ne change pas : ajouter la date du fichier évite
        // qu'un navigateur garde l'ancien script après une modification.
        $cacheKey = $version;
        if (defined('APP_ROOT')) {
            $clientFile = APP_ROOT . '/public' . $assets . '/plg_tracking/client.js';
            $modified = is_file($clientFile) ? filemtime($clientFile) : false;
            if ($modified !== false) {
                $cacheKey .= '-' . $modified;
            }
        }

        $src = $assets . '/plg_tracking/client.js?v=' . rawurlencode($cacheKey);

        $attributes = [
            'src' => $src,
            'data-endpoint' => '/tracking/api/event',
            'data-session' => $session,
            'data-page' => (string) $page,
            'data-downloads' => !empty($context['downloads']) ? '1' : '0',
            'data-outbound' => !empty($context['outbound']) ? '1' : '0',
            'data-video' => !empty($context['video']) ? '1' : '0',
            'data-respect-dnt' => $respectDnt ? '1' : '0',
            'data-respect-gpc' => $respectGpc ? '1' : '0',
        ];

        if ($scrollValues !== []) {
            $attributes['data-scroll'] = implode(',', $scrollValues);
        }

        $html = '<script';
        foreach ($attributes as $name => $value) {
            $html .= ' ' . $name . '="' . HtmlTools::escape($value) . '"';
        }

        return $html . ' defer></script>';
    }
}
