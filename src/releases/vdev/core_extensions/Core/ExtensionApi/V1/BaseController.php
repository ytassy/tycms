<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\TemplateResponse;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitCoreServices;
use YTassy\Tycms\Response\HtmlResponse;
use YTassy\Tycms\Routing\Controller\BaseController as ControllerBaseController;

class BaseController extends ControllerBaseController
{
    use TraitCoreServices;

    protected function renderAndGetTemplateResponse(
        string|PageRenderResult|ContentTemplate $content,
        ?int $spaceId = null,
        ?string $title = null,
        ?Breadcrumb $breadcrumb = null,
        bool $showSubHeaderTitle = true,
    ): TemplateResponse {
        return $this->coreServices->templates()->render(
            $content,
            $spaceId,
            $title,
            $breadcrumb,
            $showSubHeaderTitle,
        );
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
