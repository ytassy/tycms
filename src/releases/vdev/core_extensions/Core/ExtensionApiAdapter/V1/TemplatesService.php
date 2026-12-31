<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Templates;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\TemplateResponse;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Template\TemplateHelper;

final class TemplatesService extends BaseApplicationItem implements Templates
{
    public function getParams(string $templateName, ?int $spaceId = null): object
    {
        $config = $this->getSharedExtensionsClass(TemplateHelper::class)
            ->getTemplateConf($templateName, $spaceId);
        $params = $config->params ?? [];
        if (is_object($params)) {
            return $params;
        }
        if (is_string($params)) {
            $decoded = json_decode($params, true);
            $params = is_array($decoded) ? $decoded : [];
        }

        return (object) (is_array($params) ? $params : []);
    }

    public function render(
        string|PageRenderResult|ContentTemplate $content,
        ?int $spaceId = null,
        ?string $title = null,
        ?Breadcrumb $breadcrumb = null,
        bool $showSubHeaderTitle = true,
    ): TemplateResponse {
        $templateName = $this->getSharedExtensionsClass(SpaceHelper::class)
            ->getCurrentSpace()->template;
        [$conf, $template] = $this->getSharedExtensionsClass(TemplateHelper::class)
            ->getTemplateAndExtension($templateName, $spaceId);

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
            $content = new ContentTemplate(
                $content,
                true,
                false,
                title: $title,
                breadcrumb: $breadcrumb,
                showSubHeaderTitle: $showSubHeaderTitle,
            );
        }

        return new TemplateResponse($content, $template, $conf->params);
    }
}
