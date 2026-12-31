<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Champ caché dont la valeur ne vient jamais librement du navigateur.
 *
 * `fixed` lit une valeur de la version ; `context` lit une donnée serveur
 * autorisée par l'hôte ; `controlled` sera alimenté par une règle de valeur
 * lorsque les conditions seront livrées. Dans tous les cas, la valeur envoyée
 * par le client est ignorée.
 */
final class HiddenQuestionType extends AbstractQuestionType
{
    public const DEFAULT_MAX_LENGTH = 2_048;
    public const SOURCES = ['fixed', 'context', 'controlled'];

    public function getDefaultConfig(): array
    {
        return [
            'source' => 'fixed',
            'value' => '',
            'key' => '',
            'max_length' => self::DEFAULT_MAX_LENGTH,
        ];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['source', 'value', 'key', 'max_length'], 'config');

        $source = $config['source'] ?? 'fixed';

        if (!in_array($source, self::SOURCES, true)) {
            throw new FormQuestionTypeException('invalid_option', 'config.source');
        }

        $value = $config['value'] ?? '';

        if (!is_string($value)) {
            throw new FormQuestionTypeException('invalid_option', 'config.value');
        }

        $key = $config['key'] ?? '';

        if (!is_string($key) || ($key !== '' && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $key) !== 1)) {
            throw new FormQuestionTypeException('invalid_option', 'config.key');
        }

        // Une source de contexte sans clé ne pourrait jamais être reconstruite
        // par l'hôte : le refuser à l'enregistrement évite une valeur nulle
        // silencieuse en production.
        if ($source === 'context' && $key === '') {
            throw new FormQuestionTypeException('key_required', 'config.key');
        }

        $maxLength = $this->readMaxLength($config, self::DEFAULT_MAX_LENGTH, self::DEFAULT_MAX_LENGTH);

        if (mb_strlen($value) > $maxLength) {
            throw new FormQuestionTypeException('too_long', 'config.value');
        }

        return [
            'source' => $source,
            'value' => $value,
            'key' => $key,
            'max_length' => $maxLength,
        ];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        // La valeur du client n'est jamais utilisée : seule la source serveur
        // décide de la valeur persistée.
        $config = $context->question['config'] ?? [];
        $source = (string) ($config['source'] ?? 'fixed');

        if ($source === 'fixed') {
            return (string) ($config['value'] ?? '');
        }

        if ($source === 'context') {
            $key = (string) ($config['key'] ?? '');

            if ($key === '') {
                return null;
            }

            $value = $context->serverData[$key] ?? null;

            return is_string($value) ? $value : null;
        }

        // `controlled` dépend des règles de valeur, livrées avec les conditions.
        return null;
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null || $answer === '') {
            return $required ? ['required'] : [];
        }

        if (!is_string($answer)) {
            return ['invalid_type'];
        }

        $maxLength = $context->question['config']['max_length'] ?? self::DEFAULT_MAX_LENGTH;

        if (mb_strlen($answer) > $maxLength) {
            return ['too_long'];
        }

        return [];
    }

    public function getPublicConfig(array $question, FormQuestionContext $context): array
    {
        $config = $question['config'] ?? [];

        // La valeur reste côté serveur : le renderer n'a besoin que du mode.
        return [
            'source' => (string) ($config['source'] ?? 'fixed'),
            'max_length' => (int) ($config['max_length'] ?? self::DEFAULT_MAX_LENGTH),
        ];
    }
}
