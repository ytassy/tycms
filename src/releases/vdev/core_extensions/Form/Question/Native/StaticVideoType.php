<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;
use YTassy\Tycms\Lib\HtmlSanitizer\VideoEmbedUrl;

/**
 * Média vidéo statique d'une section.
 *
 * Seuls les lecteurs YouTube et Vimeo reconnus par le contrat vidéo du CMS sont
 * acceptés. L'URL est canonisée à l'enregistrement ; aucun code d'intégration
 * libre n'est conservé.
 */
final class StaticVideoType extends AbstractQuestionType
{
    public function getDefaultConfig(): array
    {
        return ['url' => ''];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['url'], 'config');

        $url = $config['url'] ?? '';

        if (!is_string($url)) {
            throw new FormQuestionTypeException('invalid_video_url', 'config.url');
        }

        $url = trim($url);

        if ($url === '') {
            return ['url' => ''];
        }

        $canonical = VideoEmbedUrl::normalize($url);

        if ($canonical === null) {
            throw new FormQuestionTypeException('invalid_video_url', 'config.url');
        }

        return ['url' => $canonical];
    }
}
