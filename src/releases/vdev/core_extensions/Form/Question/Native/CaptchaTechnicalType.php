<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Élément technique de captcha.
 *
 * Le fournisseur est déclaré dans la version, mais la difficulté et la preuve
 * restent centralisées dans Core. Aucune réponse n'est portée par ce nœud : le
 * challenge est vérifié séparément avant la persistance de la soumission.
 */
final class CaptchaTechnicalType extends AbstractQuestionType
{
    public const PROVIDERS = ['pow'];

    public function getDefaultConfig(): array
    {
        return ['provider' => 'pow'];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['provider'], 'config');

        $provider = $config['provider'] ?? 'pow';

        if (!in_array($provider, self::PROVIDERS, true)) {
            throw new FormQuestionTypeException('invalid_captcha_provider', 'config.provider');
        }

        return ['provider' => $provider];
    }

    public function getDefaultAnswer(array $question): mixed
    {
        return null;
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        return null;
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        return [];
    }

    public function getPublicConfig(array $question, FormQuestionContext $context): array
    {
        return ['provider' => 'pow'];
    }
}
