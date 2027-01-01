<?php

namespace YTassy\Tycms\CoreExts\MainTemplate;

use Configuration;
use Override;
use YTassy\Tycms\Extensions\EmailRenderContext;
use YTassy\Tycms\Extensions\ExtensionRuntimeContext;
use YTassy\Tycms\Lib\Forms\Form;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\IPageScriptProvider;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\IExtensionEvents;
use YTassy\Tycms\CoreExts\MainTemplate\Controllers\CssController;
use YTassy\Tycms\CoreExts\MainTemplate\Controllers\AdminEmailTestController;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Tools\HtmlTools;

class Template extends BaseTemplate implements IExtensionEvents
{
    public function getUnavailabilityReason(ExtensionRuntimeContext $context): ?string
    {
        return null;
    }

    public function getName(): string
    {
        return "Template principale";
    }

    /** Variables globales de couleur ; les valeurs restent définies par le CSS du thème. */
    public function getEditorColorVariables(): array
    {
        return [
            ['variable' => '--bs-primary', 'label' => 'Principale'],
            ['variable' => '--bs-secondary', 'label' => 'Secondaire'],
            ['variable' => '--bs-success', 'label' => 'Succès'],
            ['variable' => '--bs-info', 'label' => 'Information'],
            ['variable' => '--bs-warning', 'label' => 'Avertissement'],
            ['variable' => '--bs-danger', 'label' => 'Danger'],
            ['variable' => '--bs-body-color', 'label' => 'Texte'],
            ['variable' => '--bs-heading-color', 'label' => 'Titres'],
            ['variable' => '--theme-page-bg', 'label' => 'Fond de page (body)'],
            ['variable' => '--bs-body-bg', 'label' => 'Fond des composants'],
            ['variable' => '--bs-tertiary-bg', 'label' => 'Fond des surfaces claires'],
            ['variable' => '--bs-secondary-bg', 'label' => 'Fond des surfaces secondaires'],
            ['variable' => '--theme-header-bg', 'label' => 'Fond du header'],
            ['variable' => '--theme-header-color', 'label' => 'Texte du header'],
            ['variable' => '--theme-subheader-bg', 'label' => 'Fond du bandeau du titre'],
            ['variable' => '--theme-subheader-color', 'label' => 'Texte du bandeau du titre'],
            ['variable' => '--theme-breadcrumb-bg', 'label' => 'Fond du fil d’Ariane'],
            ['variable' => '--theme-breadcrumb-border-color', 'label' => 'Bordure du fil d’Ariane'],
            ['variable' => '--theme-footer-bg', 'label' => 'Fond du footer'],
            ['variable' => '--theme-footer-color', 'label' => 'Texte du footer'],
            ['variable' => '--bs-border-color', 'label' => 'Bordures'],
        ];
    }

    #[Override]
    public function prepareConfigForEditor(int $spaceId, array $params): array
    {
        // Les anciens choix sont remplacés avant la validation des nouvelles options.
        foreach (['theme_font_family', 'theme_heading_font_family'] as $name) {
            if (isset($params[$name]) && is_string($params[$name])) {
                $params[$name] = $this->coreServices->fonts()->normalizeId($params[$name]);
            }
        }

        // Initialiser le nouveau champ avant que le formulaire ajoute son défaut blanc.
        // La première sauvegarde conserve ainsi le rendu des configurations existantes.
        $params['theme_components_bg'] ??= $params['theme_body_bg'] ?? '#FFFFFF';

        // Ces zones utilisaient jusqu'ici le fond des surfaces claires.
        $params['theme_header_bg'] ??= $params['theme_surface_bg'] ?? '#F8F9FA';
        $params['theme_subheader_bg'] ??= $params['theme_surface_bg'] ?? '#F8F9FA';
        $params['theme_subheader_color'] ??= $params['theme_heading_color'] ?? '#1A1A1A';

        // Le fil d'Ariane reprend l'habillage existant tant qu'aucun réglage
        // propre n'a été enregistré. La bordure et les marges restent neutres.
        $params['theme_breadcrumb_bg'] ??= $params['theme_subheader_bg'];
        $params['theme_breadcrumb_border_color'] ??= $params['theme_border_color'] ?? '#DEE2E6';
        $params['theme_breadcrumb_border_width'] ??= 0;
        $params['theme_breadcrumb_padding_y'] ??= 0;
        $params['theme_breadcrumb_padding_x'] ??= 0;
        $params['theme_footer_bg'] ??= $params['theme_surface_bg'] ?? '#F8F9FA';
        $params['theme_header_color'] ??= $params['theme_body_color'] ?? '#1A1A1A';

        // Initialiser les couleurs de menu avant les défauts statiques du formulaire.
        $params['theme_menu_active_bg'] ??= $params['theme_header_bg'];
        $params['theme_menu_hover_color'] ??= $params['theme_header_color'];
        $params['theme_menu_active_color'] ??= $params['theme_header_color'];

        return $params;
    }

    /**
     * Rendu du fil d'Ariane propre à la template Main.
     *
     * Le Core transporte seulement les données ; une autre template peut
     * produire un balisage différent ou ignorer le fil.
     */
    public function renderBreadcrumb(?Breadcrumb $breadcrumb): string
    {
        if ($breadcrumb === null || $breadcrumb->isEmpty()) {
            return '';
        }

        $lastIndex = count($breadcrumb->items) - 1;
        $html = '<nav class="main-template-breadcrumb" aria-label="Fil d’Ariane">'
            . '<ol class="breadcrumb mb-0">';

        foreach ($breadcrumb->items as $index => $item) {
            $isCurrent = $index === $lastIndex;
            $html .= '<li class="breadcrumb-item' . ($isCurrent ? ' active' : '') . '"'
                . ($isCurrent ? ' aria-current="page"' : '') . '>';

            // Le dernier élément est la page courante et ne pointe pas vers
            // elle-même. Un élément intermédiaire sans URL reste du texte.
            if (!$isCurrent && $item->url !== null) {
                $html .= '<a href="' . HtmlTools::escape($item->url) . '">'
                    . HtmlTools::escape($item->label) . '</a>';
            } else {
                $html .= HtmlTools::escape($item->label);
            }

            $html .= '</li>';
        }

        return $html . '</ol></nav>';
    }

    public function getVersion(): string
    {
        return APP_VERSION;
    }

    public function getIconClass(): string
    {
        return "fa-solid fa-palette";
    }
    
    #[Override]
	protected function _getMigrations(): array
	{
		return [
            //'1.0.2' => [ Mig_1_0_2::class ] 
        ];
	}

    public function getControllers(): array
    {
        return [
            new CssController($this),
            new AdminEmailTestController($this),
        ];
    }

    public function coreOnRegisterMenuTypes(): array { return []; }

    public function coreOnRegisterAclPermissions(): ?BasePermissions { return null; }


    public function coreLanguageCatalogFiles(): array
    {
        return [
            'fr' => __DIR__ . '/Languages/fr.php',
            'en' => __DIR__ . '/Languages/en.php',
        ];
    }

    public function coreRegisterConfigForm(): ?Form {
        $conf = new Config($this);
        return $conf->getConfigForm();
    }

    /** La vue ajoute l’essai d’e-mail et les avertissements propres à la Template. */
    #[Override]
    public function getConfigViewComponentName(): ?string
    {
        return 'main-template/config';
    }

    /** Le menu principal et le pied de page restent dans le Space configuré ou ses parents. */
    public function assertConfigSubmissionAllowed(int $spaceId, object $params): void
    {
        $allowedSpaceIds = $this->coreServices->spaces()->getSpaceIdsWithParents($spaceId);

        $mainMenuId = $params->main_menu_id ?? null;
        if ($mainMenuId !== null) {
            $menu = null;
            foreach ($allowedSpaceIds as $allowedSpaceId) {
                foreach ($this->coreServices->menus()->getMenusAnItemsOfSpace($allowedSpaceId) as $candidate) {
                    if ($candidate->id === (int) $mainMenuId) {
                        $menu = $candidate;
                        break 2;
                    }
                }
            }
            if ($menu === null) {
                ExceptionResponse::throwWarning('Le menu principal doit appartenir à cet espace ou à un parent.');
            }
        }

        $footerPageId = $params->footer_page_id ?? null;
        if ($footerPageId !== null) {
            $page = $this->coreServices->pages()->getPage((int) $footerPageId);
            if ($page === null || $page->status !== 1
                || !in_array($page->space_id, $allowedSpaceIds, true)) {
                ExceptionResponse::throwWarning('La page de pied de page doit être publiée dans cet espace ou un parent.');
            }
        }

        // Le lien des préférences reste dans le Space configuré : le catalogue
        // ne propose que ses éléments de menu et l’URL publique est résolue
        // dans ce même contexte.
        $preferencesItemId = $params->notification_preferences_menu_item_id ?? null;
        if ($preferencesItemId !== null) {
            $preferencesItemFound = false;
            foreach ($this->coreServices->menus()->getMenusAnItemsOfSpace($spaceId) as $menu) {
                foreach ($menu->items as $item) {
                    if ($item->id === (int) $preferencesItemId) {
                        $preferencesItemFound = true;
                        break 2;
                    }
                }
            }

            if (!$preferencesItemFound) {
                ExceptionResponse::throwWarning('L’élément de menu des préférences de notification doit appartenir à cet espace.');
            }
        }
    }


    public function render(mixed $content, object $templateParams): string
    {
        $messages = $this->pendingMessageQueue->flush();

        [$currentMenu, $currentMenuItem] = $this->coreServices->menus()->getCurrentMenu();

        $space = $this->coreServices->spaces()->getCurrentSpace();
        $publicLocale = $this->coreServices->languages()->locale()
            ?? $this->coreServices->languages()->getDefaultLocale($space->id);
        $homeUrl = $this->coreServices->languages()->publicPath('/') ?? '/';

        $conf = new Configuration();

        // Exécution de la template
        return (function(string $file, array $variables): string {
            extract($variables, EXTR_SKIP);
            
            ob_start();
            include $file;
            return ob_get_clean();
        })(__DIR__ . '/base.php', [
            'content' => $content,
            'messages' => $messages,
            'params' => $templateParams,
            'currentMenu' => $currentMenu,
            'currentMenuItem' => $currentMenuItem,
            'space' => $space,
            'publicLocale' => $publicLocale,
            'homeUrl' => $homeUrl,
            'global_conf' => $conf,
            'vueGlobalConf' => $this->getRiaGlobalVariable(),
            '_' => fn (?string $code = null): string => $this->coreServices->languages()->translate($code),

        ]);

    }

    /**
     * Balises de script globales des extensions chargées.
     *
     * Le contrat IPageScriptProvider évite que la template connaisse une
     * extension précise. Les extensions restent responsables de l'échappement
     * de leurs valeurs et de la pertinence de leur tag pour la page courante.
     */
    public function pageScriptTags(): string
    {
        $tags = '';

        foreach ($this->app->getExtensions() as $extension) {
            if ($extension instanceof IPageScriptProvider) {
                $tags .= $extension->corePageScriptTags();
            }
        }

        return $tags;
    }

    public function renderEmail(
        string $content,
        object $templateParams,
        string $mode,
        EmailRenderContext $context,
    ): string {
        return EmailRenderer::render($content, $templateParams, $mode, $context);
    }
    

}
