<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

/**
 * Espace vertical borné.
 *
 * Seule une hauteur entière entre 4 et 200 pixels est acceptée : aucune classe
 * ni aucun style libre n'est stocké dans le contenu.
 */
final class StaticSpacerType extends AbstractQuestionType
{
    public const DEFAULT_HEIGHT = 16;
    public const MIN_HEIGHT = 4;
    public const MAX_HEIGHT = 200;

    public function getDefaultConfig(): array
    {
        return ['height' => self::DEFAULT_HEIGHT];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['height'], 'config');

        return [
            'height' => $this->readIntOption(
                $config,
                'height',
                self::DEFAULT_HEIGHT,
                self::MIN_HEIGHT,
                self::MAX_HEIGHT,
            ),
        ];
    }
}
