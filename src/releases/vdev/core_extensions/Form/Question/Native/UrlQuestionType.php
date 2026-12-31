<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * URL HTTP ou HTTPS.
 *
 * Seuls les schémas HTTP(S) sont admis : un schéma `javascript:` ou `data:`
 * ne doit jamais être stocké puis rendu comme un lien. La valeur est conservée
 * telle quelle après trim, sans normalisation de casse du chemin.
 */
final class UrlQuestionType extends AbstractQuestionType
{
    public const DEFAULT_MAX_LENGTH = 2_048;

    public function getDefaultConfig(): array
    {
        return ['max_length' => self::DEFAULT_MAX_LENGTH];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['max_length'], 'config');

        return ['max_length' => $this->readMaxLength($config, self::DEFAULT_MAX_LENGTH, self::DEFAULT_MAX_LENGTH)];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return null;
        }

        if (!is_string($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        return trim($answer);
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null || $answer === '') {
            return $required ? ['required'] : [];
        }

        $codes = [];
        $maxLength = $context->question['config']['max_length'] ?? self::DEFAULT_MAX_LENGTH;

        if (mb_strlen($answer) > $maxLength) {
            $codes[] = 'too_long';
        }

        if (!$this->isHttpUrl($answer)) {
            $codes[] = 'invalid_url';
        }

        return $codes;
    }

    /** Vérifie le schéma et la forme sans résolution réseau. */
    private function isHttpUrl(string $value): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return false;
        }

        $parts = parse_url($value);

        if ($parts === false) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = (string) ($parts['host'] ?? '');

        return $host !== '' && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }
}
