<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

/**
 * Liaison d'un challenge captcha à la soumission d'un formulaire.
 *
 * Le contexte est construit à partir des revendications du jeton de soumission,
 * jamais d'un identifiant fourni librement par le navigateur. Il est identique
 * à la création du challenge et à sa vérification, ce qui empêche de réutiliser
 * une preuve pour un autre formulaire, une autre version ou un autre hôte.
 */
final class FormCaptchaContext
{
    public const PURPOSE = 'form-submission';

    /**
     * La version déclare-t-elle un élément captcha ?
     *
     * @param array<string, mixed> $content
     */
    public static function declaresCaptcha(array $content): bool
    {
        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (is_array($element) && ($element['type'] ?? null) === 'form.technical.captcha') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Contexte technique non sensible, identique pour créer et vérifier.
     *
     * @param array<string, mixed> $claims Revendications du jeton de soumission.
     * @return array<string, int|string>
     */
    public static function fromClaims(array $claims): array
    {
        $context = [];

        foreach (['form_id', 'version_id'] as $key) {
            $value = $claims[$key] ?? null;

            if (is_int($value) && $value > 0) {
                $context[$key] = $value;
            }
        }

        foreach (['owner_extension', 'owner_type', 'owner_id'] as $key) {
            $value = $claims[$key] ?? null;

            if (is_string($value) && $value !== '' && mb_strlen($value) <= 191) {
                $context[$key] = $value;
            }
        }

        return $context;
    }

    /**
     * Données publiques du captcha, ou `null` si la version n'en déclare pas.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $claims
     * @return array{purpose: string, context: array<string, int|string>}|null
     */
    public static function publicPayload(array $content, array $claims): ?array
    {
        if (!self::declaresCaptcha($content)) {
            return null;
        }

        return [
            'purpose' => self::PURPOSE,
            'context' => self::fromClaims($claims),
        ];
    }
}
