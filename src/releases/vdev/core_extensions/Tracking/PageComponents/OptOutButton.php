<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\PageComponents;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageComponent;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageEditContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageNormalizationContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use Throwable;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;
use YTassy\Tycms\Lib\Forms\Form;
use YTassy\Tycms\Tools\HtmlTools;

/**
 * Composant de page « Bouton de non-suivi ».
 *
 * Le bouton est un simple lien vers la route technique d'opt-out : aucun
 * JavaScript n'est nécessaire et le cookie reste HttpOnly. Lorsque le
 * navigateur a déjà refusé le suivi, le composant propose de le réactiver.
 */
final class OptOutButton extends PageComponent
{
    use TraitTrackingHelpers;

    private const DEFAULT_LABEL = 'Désactiver le suivi';

    private const DEFAULT_DESCRIPTION = 'Vous pouvez refuser la mesure d’audience. Ce choix est conservé sur ce navigateur.';

    public static function getId(): string
    {
        return 'tracking.optout';
    }

    public static function getLabel(): string
    {
        return 'Bouton de non-suivi';
    }

    public static function getCategory(): string
    {
        return 'Confidentialité';
    }

    public static function getDefaultData(): array
    {
        return [
            'label' => self::DEFAULT_LABEL,
            'description' => self::DEFAULT_DESCRIPTION,
        ];
    }

    public static function getPropsSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'label' => ['type' => ['string', 'object']],
                'description' => ['type' => ['string', 'object']],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getGeneralForm(PageEditContext $context): Form
    {
        return (new Form($this))->setId('tracking.page.optout')->setHideSingleSectionTab()
            ->addSection('general', 'Bouton de non-suivi')
            ->addField('general', 'label', 'core.localized_text', [
                'label' => 'Libellé du bouton',
                'default' => self::DEFAULT_LABEL,
                'maxLength' => 200,
            ])
            ->addField('general', 'description', 'core.localized_text', [
                'label' => 'Texte d’accompagnement',
                'default' => self::DEFAULT_DESCRIPTION,
                'maxLength' => 500,
            ]);
    }

    public function normalizeData(object $data, PageNormalizationContext $context): object
    {
        $data = clone $data;
        $data->label = $this->normalizeText($data->label ?? self::DEFAULT_LABEL, 200);
        $data->description = $this->normalizeText($data->description ?? self::DEFAULT_DESCRIPTION, 500);

        return $data;
    }

    public function render(object $node, PageRenderContext $context): string
    {
        $label = trim($context->text($node->props->label ?? self::DEFAULT_LABEL));
        if ($label === '') {
            $label = self::DEFAULT_LABEL;
        }

        $description = trim($context->text($node->props->description ?? self::DEFAULT_DESCRIPTION));

        // L'aperçu montre le rendu sans poser de cookie dans le navigateur de
        // l'administrateur. Seul le mode public rend les liens actifs.
        if ($context->mode !== PageRenderMode::PUBLIC) {
            return $this->renderPreview($label, $description);
        }

        // Si le suivi est désactivé pour ce Space, le bouton n'a aucun effet :
        // mieux vaut ne rien afficher qu'un réglage trompeur. Une configuration
        // illisible ne doit pas casser le rendu de la page hôte.
        try {
            $enabled = (bool) $this->trackingConfigHelper->configuration($context->spaceId)['enabled'];
        } catch (Throwable) {
            return '';
        }

        if (!$enabled) {
            return '';
        }

        $optOutCookie = $this->request?->cookie('ty_tracking_optout', '');
        $optedOut = is_string($optOutCookie) && $optOutCookie === '1';
        $redirect = $this->currentPath();

        $content = '<div class="tracking-optout">';
        if ($description !== '') {
            $content .= '<p class="mb-2">' . HtmlTools::escape($description) . '</p>';
        }

        if ($optedOut) {
            $csrf = HtmlTools::escape($this->session->getCsrfToken());
            $content .= '<p class="mb-0 text-body-secondary">Le suivi est désactivé pour ce navigateur.</p>'
                . '<form method="post" action="/tracking/optin" class="mt-2">'
                . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
                . '<input type="hidden" name="redirect" value="' . HtmlTools::escape($redirect) . '">'
                . '<button type="submit" class="btn btn-sm btn-outline-secondary">Réactiver le suivi</button>'
                . '</form>';
        } else {
            $url = '/tracking/optout?redirect=' . rawurlencode($redirect);
            $content .= '<a class="btn btn-outline-secondary" href="' . HtmlTools::escape($url) . '">'
                . HtmlTools::escape($label) . '</a>';
        }

        return $content . '</div>';
    }

    private function renderPreview(string $label, string $description): string
    {
        $content = '<div class="tracking-optout border rounded p-3">';
        if ($description !== '') {
            $content .= '<p class="mb-2">' . HtmlTools::escape($description) . '</p>';
        }

        return $content . '<span class="btn btn-outline-secondary disabled" aria-disabled="true">'
            . HtmlTools::escape($label) . '</span></div>';
    }

    private function currentPath(): string
    {
        $path = trim((string) ($this->request->path ?? ''));
        if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//')
            || str_contains($path, '\\') || str_contains($path, '..')
            || preg_match('/[\x00-\x20\x7f]/', $path) === 1) {
            return '/';
        }

        return mb_substr($path, 0, 500);
    }
}
