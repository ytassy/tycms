<?php

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\Application;
use Override;
use YTassy\Tycms\CoreExts\Core\Models\Menu;
use YTassy\Tycms\CoreExts\Core\Models\Page;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderResult;
use YTassy\Tycms\Tools\HtmlTools;
use YTassy\Tycms\CoreExts\Core\Models\MenuItem;
use YTassy\Tycms\CoreExts\Core\Views\Login;
use YTassy\Tycms\Response\HtmlResponse;
use YTassy\Tycms\Exceptions\NotFoundException;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\CoreExts\Core\Controllers\CoreController;
use YTassy\Tycms\CoreExts\Core\Views\Admin\Home;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Route;

class PageController extends CoreController
{
    
    public function page(Route $_route, array $_route_data)
    {
        $menuItem = $_route_data['menu_item'];
        $menu = $_route_data['menu'];

        $pageId = $menuItem->params->page_id;

        // Une entrée de menu ne rend que la page publiée de son propre Space.
        $page = is_int($pageId) ? $this->corePageHelper->getPage($pageId) : null;
        if ($page === null || $page->status !== 1
            || ($menu !== null && $page->space_id !== $menu->space_id)) {
            throw new NotFoundException();
        }

        $content = $this->withPageEditButton($this->corePageHelper->renderPage($pageId), $page);

        return $this->renderAndGetTemplateResponse($content);
        
    }

    /** Ajoute un lien d'édition fixe au coin supérieur droit pour les éditeurs. */
    private function withPageEditButton(PageRenderResult $content, Page $page): PageRenderResult|ContentTemplate
    {
        $url = $this->pageEditUrl($page);
        if ($url === null) return $content;

        $style = 'position:absolute;top:0;right:0;z-index:1;display:inline-flex;align-items:center;'
            . 'gap:.25rem;padding:.25rem .45rem;border-radius:.3rem;'
            . 'font-size:.7rem;font-weight:600;line-height:1;text-decoration:none;';
        $icon = '<i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>';
        // Le style est autonome : il fonctionne aussi dans une template personnalisée.
        $styleTag = '<style>.tycms-page-edit{background:transparent;color:var(--bs-body-color,#212529);'
            . 'border:1px solid currentColor;opacity:.35;transition:opacity .15s,background-color .15s,color .15s,border-color .15s}'
            . '.tycms-page-edit:hover,.tycms-page-edit:focus-visible{opacity:1;background:var(--bs-primary,#0d6efd);'
            . 'color:#fff;border-color:transparent}</style>';
        // Conteneur de hauteur nulle : le bouton ne décale pas le contenu de <main>.
        $button = $styleTag . '<div class="tycms-page-edit-bar" style="position:relative;height:0">'
            . '<a class="tycms-page-edit" href="' . HtmlTools::escape($url)
            . '" title="Modifier la page" aria-label="Modifier la page"'
            . ' style="' . $style . '">' . $icon . '<span>page</span></a></div>';

        return new ContentTemplate(
            $button . $content->getHtml(false),
            $content->container,
            $content->containerFluid,
        );
    }

    /** Un lien n'est proposé que si la lecture et l'édition sont réellement autorisées. */
    private function pageEditUrl(Page $page): ?string
    {
        if (!array_key_exists('AdministratorHome', $this->router->getAllRoutes())) return null;

        $canRead = $this->coreAclHelper->hasGlobalPermission(Permissions::PAGE_READ, $page->space_id);
        $canEdit = $this->coreAclHelper->hasGlobalPermission(Permissions::PAGE_CRUD, $page->space_id)
            && ($page->type !== 1 || $this->coreAclHelper->isRoot());
        if (!$canRead || !$canEdit) return null;

        return $this->url('AdministratorHome') . '#/content/pages/' . $page->id . '/edit';
    }

}
