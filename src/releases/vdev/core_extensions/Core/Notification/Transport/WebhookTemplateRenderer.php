<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Rendu des modèles d'un webhook générique.
 *
 * L'utilisateur écrit une URL et, s'il le souhaite, un corps de requête avec
 * des placeholders. Le contexte d'insertion décide de l'encodage :
 *
 * - URL et corps de formulaire : valeur encodée en pourcentage, pour qu'un
 *   texte avec `&`, `=`, `%` ou un espace ne casse pas la requête ;
 * - corps JSON : valeur échappée pour être insérée **entre guillemets**, par
 *   exemple `{"msg": "@@TEXT@@"}`. Le guillemet fait partie du modèle, pas du
 *   placeholder.
 *
 * Aucune valeur n'est insérée brute : un texte de notification ne doit pas
 * pouvoir ajouter un paramètre, fermer une chaîne JSON ou changer la cible.
 * Le canal vérifie ensuite qu'un corps JSON reste valide avant l'envoi.
 */
final class WebhookTemplateRenderer
{
    /** Placeholders acceptés dans une URL ou un corps. */
    public const PLACEHOLDERS = ['@@TEXT@@', '@@TITLE@@', '@@BODY@@', '@@URL@@'];

    /** Valeur neutre utilisée pour valider une URL modèle avant l'envoi. */
    private const SAMPLE_VALUE = 'exemple';

    /** Un jeton de placeholder, strictement en majuscules. */
    private const TOKEN_PATTERN = '/@@[A-Z_]+@@/';

    /**
     * Refuse un placeholder inconnu.
     *
     * Une faute de frappe (`@@TXET@@`) laisserait sinon le texte littéral dans
     * la requête, sans message clair pour l'utilisateur.
     *
     * @throws \InvalidArgumentException
     */
    public static function assertKnownPlaceholders(string ...$templates): void
    {
        foreach ($templates as $template) {
            preg_match_all(self::TOKEN_PATTERN, $template, $matches);

            foreach ($matches[0] as $token) {
                if (!in_array($token, self::PLACEHOLDERS, true)) {
                    throw new \InvalidArgumentException(sprintf(
                        'Placeholder inconnu : %s. Utilisez %s.',
                        $token,
                        implode(', ', self::PLACEHOLDERS),
                    ));
                }
            }
        }
    }

    /**
     * Valeurs fournies par le canal, avant encodage.
     *
     * `@@TEXT@@` reprend le format des autres canaux : le titre puis le corps,
     * sur deux lignes. `@@URL@@` reste vide quand la notification n'a pas de
     * destination interne.
     *
     * @return array<string, string>
     */
    public static function values(string $title, string $message, ?string $clickUrl): array
    {
        return [
            '@@TEXT@@' => trim($title . "\n" . $message),
            '@@TITLE@@' => $title,
            '@@BODY@@' => $message,
            '@@URL@@' => $clickUrl ?? '',
        ];
    }

    /**
     * Rendu pour une URL ou un corps de formulaire.
     *
     * @param array<string, string> $values
     */
    public static function renderEncoded(string $template, array $values): string
    {
        return self::replace($template, $values, static fn (string $value): string => rawurlencode($value));
    }

    /**
     * Rendu pour un corps JSON : la valeur est échappée sans ses guillemets.
     *
     * @param array<string, string> $values
     *
     * @throws NotificationException
     */
    public static function renderJson(string $template, array $values): string
    {
        return self::replace($template, $values, static function (string $value): string {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($encoded === false || strlen($encoded) < 2) {
                throw new NotificationException(failureCode: 'invalid_template');
            }

            // Retirer les guillemets englobants : le modèle porte les siens.
            return substr($encoded, 1, -1);
        });
    }

    /**
     * URL modèle dont les placeholders sont remplacés par une valeur neutre.
     *
     * Sert à valider la forme de l'URL à l'enregistrement de la connexion, sans
     * exécuter le rendu réel ni résoudre le DNS.
     */
    public static function sample(string $template): string
    {
        return self::replace(
            $template,
            array_fill_keys(self::PLACEHOLDERS, self::SAMPLE_VALUE),
            static fn (string $value): string => rawurlencode($value),
        );
    }

    /**
     * @param array<string, string> $values
     * @param callable(string): string $encoder
     */
    private static function replace(string $template, array $values, callable $encoder): string
    {
        $replacements = [];

        foreach ($values as $token => $value) {
            $replacements[$token] = $encoder($value);
        }

        return strtr($template, $replacements);
    }
}
