<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventDefinition;

/**
 * Rendu des textes d’une notification.
 *
 * Les textes viennent de la définition, les valeurs de la charge utile déjà
 * journalisée. Le job de fan-out ne fait aucune lecture métier pour compléter
 * un nom : une variable absente devient une chaîne vide, sans validation de
 * schéma.
 *
 * Le résultat est du texte brut, jamais du HTML. L’interface et l’e-mail
 * échappent le contenu à l’affichage. Le titre est ramené sur une seule ligne :
 * il peut servir de sujet d’e-mail, où un retour chariot ouvrirait une
 * injection d’en-tête.
 */
final class NotificationTextRenderer
{
    /** Longueur de la colonne `notifications.title`. */
    public const TITLE_MAX_LENGTH = 255;

    /** Borne de sécurité du corps stocké, très au-dessus des modèles du Core. */
    public const BODY_MAX_LENGTH = 5000;

    /** Variable `{chemin.pointe}` : clés simples ou imbriquées. */
    private const VARIABLE_PATTERN = '/\{([A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)*)\}/';

    /**
     * Titre commun, mono-ligne et borné à la colonne.
     *
     * Le titre accepte les mêmes variables que les corps, mais il est rendu une
     * seule fois : il ne peut pas dépendre du destinataire.
     *
     * @param array<string, mixed> $data Charge utile de `event_log`.
     */
    public static function title(EventDefinition $definition, array $data = []): string
    {
        $title = self::render((string) ($definition->title ?? ''), $data);

        // `\s+` couvre les retours chariot, les sauts de ligne et les tabulations.
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));

        return mb_substr($title, 0, self::TITLE_MAX_LENGTH);
    }

    /**
     * Corps adapté au destinataire.
     *
     * @param array<string, mixed> $data Charge utile de `event_log`.
     */
    public static function body(EventDefinition $definition, array $data, bool $forActor): string
    {
        $template = (string) ($forActor ? $definition->bodySelf : $definition->bodyOthers);

        return self::normaliseBody(self::render($template, $data));
    }

    /**
     * Remplace les variables par leur valeur scalaire.
     *
     * Une valeur absente, nulle ou non scalaire devient une chaîne vide : le
     * texte reste lisible et aucune structure PHP ne fuit dans la notification.
     *
     * @param array<string, mixed> $data
     */
    private static function render(string $template, array $data): string
    {
        $rendered = preg_replace_callback(
            self::VARIABLE_PATTERN,
            static function (array $match) use ($data): string {
                $value = self::valueAt($data, $match[1]);

                return $value ?? '';
            },
            $template,
        );

        return $rendered ?? $template;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function valueAt(array $data, string $path): ?string
    {
        $value = $data;

        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }

            $value = $value[$key];
        }

        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return null;
    }

    /** Conserve les sauts de ligne utiles, retire les caractères de contrôle. */
    private static function normaliseBody(string $body): string
    {
        $body = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $body);

        return mb_substr(trim($body), 0, self::BODY_MAX_LENGTH);
    }
}
