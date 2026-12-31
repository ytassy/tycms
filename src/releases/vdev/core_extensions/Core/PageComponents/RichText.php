<?php

namespace YTassy\Tycms\CoreExts\Core\PageComponents;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

/** Composant Texte riche fourni par Core. */
final class RichText extends CorePageComponent
{
    public static function getId(): string
    {
        return 'core.rich-text';
    }

    public static function getLabel(): string
    {
        return 'Texte riche';
    }

    public static function getCategory(): string
    {
        return 'Contenu';
    }

    public static function getPropsSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'content' => ['type' => 'string'],
            ],
            'additionalProperties' => false,
        ];
    }

    public static function getDefaultData(): array
    {
        return ['content' => ''];
    }

    public static function getFormVueComponentName(): string
    {
        return 'core/rich-text';
    }

    public static function getCanvasVueComponentName(): string
    {
        return 'core/rich-text';
    }

    public static function getEditorFields(): array
    {
        return [['name' => 'content', 'label' => 'Contenu', 'type' => 'rich', 'localized' => true, 'maxLength' => HtmlSanitizer::MAX_HTML_BYTES]];
    }

    private function shortCodes(string $html, PageRenderContext $context): string
    {
        return str_contains($html, '[[') ? $this->coreShortCodeHelper->applyShortCodes($html, $context->spaceId) : $html;
    }

    public function render(object $item, PageRenderContext $context): string
    {
        return $this->shortCodes($context->text($item->props->content ?? ''), $context);
    }
}
