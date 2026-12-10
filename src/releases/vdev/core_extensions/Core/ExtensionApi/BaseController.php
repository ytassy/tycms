<?php

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi;

use YTassy\Tycms\CoreExts\Core\Helper\Page\Renderer\PageRenderResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseView;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Template\TemplateResponse;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits\TraitCoreSharedHelpers;
use YTassy\Tycms\Response\HtmlResponse;
use YTassy\Tycms\Routing\Controller\BaseController as ControllerBaseController;

class BaseController extends ControllerBaseController
{
    use TraitCoreSharedHelpers;

    protected function renderAndGetTemplateResponse(
        string|PageRenderResult|ContentTemplate $content,
        ?int $spaceId = null,
        ?string $title = null,
        ?Breadcrumb $breadcrumb = null,
        bool $showSubHeaderTitle = true,
    ): TemplateResponse {

        $templateName = $this->coreSpaceHelper->getCurrentSpace()->template;
        
        [$conf, $template] = $this->coreTemplateHelper->getTemplateAndExtension($templateName, $spaceId);

        // Convertir le résultat du moteur de page en contenu de template en
        // conservant le titre et le fil d'Ariane fournis par le contrôleur.
        if ($content instanceof PageRenderResult) {
            $content = new ContentTemplate(
                $content->getHtml(false),
                $content->container,
                $content->containerFluid,
                title: $title,
                breadcrumb: $breadcrumb,
                showSubHeaderTitle: $showSubHeaderTitle,
            );
        } elseif (is_string($content) && ($title !== null || $breadcrumb !== null)) {
            // Une chaîne conserve le conteneur historique de la template ;
            // elle n'est enveloppée que si des métadonnées sont demandées.
            $content = new ContentTemplate(
                $content,
                true,
                false,
                title: $title,
                breadcrumb: $breadcrumb,
                showSubHeaderTitle: $showSubHeaderTitle,
            );
        }

        $response = new TemplateResponse($content, $template, $conf->params);
        return $response;
    }

    protected function getViewResponse(
        BaseView $view,
        bool $useTemplate = true,
        ?string $title = null,
        ?Breadcrumb $breadcrumb = null,
        bool $showSubHeaderTitle = true,
    ): HtmlResponse {
        $html = $view->render();

        if ($useTemplate) {
            // Le titre et le fil peuvent être portés par la vue ou fournis par
            // le contrôleur ; le contrôleur garde la priorité explicite.
            return $this->renderAndGetTemplateResponse(
                new ContentTemplate(
                    $html,
                    $view->container,
                    $view->containerFluid,
                    $view->vueMode,
                    $title ?? $view->title,
                    $breadcrumb ?? $view->breadcrumb,
                    $showSubHeaderTitle,
                ),
            );
        }

        return new HtmlResponse($html);
    }
}

