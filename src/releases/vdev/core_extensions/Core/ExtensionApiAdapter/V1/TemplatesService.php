<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\CoreServices;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Templates;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\TemplateResponse;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\ShortCodeHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Template\TemplateHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\DiagramShortCode;

final class TemplatesService extends BaseApplicationItem implements Templates
{
    public function getRiaGlobalVariables(array $templateColors): array
    {
        $services = $this->getExtensionService(CoreServices::class);
        $space = $services->spaces()->getCurrentSpace();
        $languages = $services->languages();
        $publicLocale = $languages->locale() ?? $languages->getDefaultLocale($space->id);
        $defaultLocale = $languages->getDefaultLocale($space->id);
        $availableLocales = array_map(
            static fn ($language): string => $language->locale,
            $languages->listActiveForSpace($space->id),
        );
        $configuration = $this->getSharedExtensionsClass(ShortCodeHelper::class)
            ->configuration($space->id);

        return [
            'templateColors' => $templateColors,
            'acl' => [
                'user_is_root' => $services->acl()->isRoot(),
                'user_global_roles' => $services->acl()->getUserGlobalRoles(),
                'space_parent_ids' => $services->spaces()->getSpaceParentIds(),
                'user_global_permissions' => $services->acl()->getUserGlobalPermissions(true),
            ],
            'shortcodes' => [
                'mermaid' => DiagramShortCode::getDefaultOptions($configuration),
            ],
            'markdown' => [
                'maxInputBytes' => (int) $this->app->getConf()->markdown_max_input_bytes,
                'warnAtPercent' => (int) $this->app->getConf()->markdown_warn_at_percent,
            ],
            'space' => $space,
            'user' => $services->users()->getUser(),
            'extensions' => array_keys($this->app->getExtensions()),
            'csrfToken' => $this->session->getCsrfToken(),
            'timezones' => self::timezones(),
            'language' => [
                'locale' => $publicLocale,
                'defaultLocale' => $defaultLocale,
                'availableLocales' => $availableLocales,
                'messages' => $languages->dictionaryForSpace($space->id, $publicLocale),
            ],
        ];
    }

    /** @return array<string, string> */
    private static function timezones(): array
    {
        static $timezones;
        if ($timezones === null) {
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $entries = [];
            foreach (\DateTimeZone::listIdentifiers() as $identifier) {
                $offset = (new \DateTimeZone($identifier))->getOffset($now);
                $sign = $offset < 0 ? '-' : '+';
                $absoluteOffset = abs($offset);
                $entries[] = [
                    'identifier' => $identifier,
                    'offset' => $offset,
                    'label' => sprintf(
                        'UTC%s%02d:%02d — %s',
                        $sign,
                        intdiv($absoluteOffset, 3600),
                        intdiv($absoluteOffset % 3600, 60),
                        $identifier,
                    ),
                ];
            }

            usort(
                $entries,
                static fn (array $left, array $right): int =>
                    ($left['offset'] <=> $right['offset'])
                    ?: strcmp($left['identifier'], $right['identifier']),
            );
            $timezones = array_column($entries, 'label', 'identifier');
        }

        return $timezones;
    }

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
