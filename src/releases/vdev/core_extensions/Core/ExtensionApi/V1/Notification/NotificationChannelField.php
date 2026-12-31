<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification;

use InvalidArgumentException;

/**
 * Champ de configuration d'une connexion de canal d'extension.
 *
 * Le canal décrit ses champs, Core rend le formulaire et stocke les valeurs.
 * Les champs `secret` ne sont jamais renvoyés : leur valeur est chiffrée dans
 * la colonne `secret` de la connexion, alors que les autres vont dans `config`.
 *
 * Les types disponibles restent volontairement peu nombreux : `text`, `url`
 * (HTTPS uniquement), `number`, `select` et `secret`. Une extension qui a un
 * besoin plus spécifique valide dans son `validator` ou utilise `text`.
 */
final readonly class NotificationChannelField
{
    public const TYPES = ['text', 'url', 'number', 'select', 'secret'];

    public const NAME_PATTERN = '/\A[a-z][a-z0-9_]{0,63}\z/';

    public const LABEL_MAX_LENGTH = 100;
    public const DESCRIPTION_MAX_LENGTH = 500;
    public const PLACEHOLDER_MAX_LENGTH = 200;
    public const MAX_LENGTH_MAX = 5000;

    /** Nom machine, utilisé comme clé dans `config` ou `secret`. */
    public string $name;

    public string $label;

    /** `text`, `url`, `number`, `select` ou `secret`. */
    public string $type;

    public bool $required;

    public int $maxLength;

    /** @var array<string, string> Valeur => libellé, pour `select`. */
    public array $options;

    /** Expression PCRE facultative, appliquée côté serveur. */
    public ?string $pattern;

    public string $placeholder;

    public string $description;

    /**
     * @param array<mixed> $options
     */
    public function __construct(
        string $name,
        string $label,
        string $type = 'text',
        bool $required = false,
        int $maxLength = 255,
        array $options = [],
        ?string $pattern = null,
        string $placeholder = '',
        string $description = '',
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Nom de champ de notification invalide : "%s".',
                $name,
            ));
        }

        $label = trim($label);
        if ($label === '' || mb_strlen($label) > self::LABEL_MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'Libellé invalide pour le champ "%s".',
                $name,
            ));
        }

        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Type invalide pour le champ "%s" : "%s".',
                $name,
                $type,
            ));
        }

        if ($maxLength < 1 || $maxLength > self::MAX_LENGTH_MAX) {
            throw new InvalidArgumentException(sprintf(
                'Longueur maximale invalide pour le champ "%s".',
                $name,
            ));
        }

        $validatedOptions = [];

        if ($type === 'select') {
            if ($options === []) {
                throw new InvalidArgumentException(sprintf(
                    'Le champ de sélection "%s" doit proposer des options.',
                    $name,
                ));
            }

            foreach ($options as $value => $optionLabel) {
                if (!is_string($value) || preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/', $value) !== 1
                    || !is_string($optionLabel) || trim($optionLabel) === ''
                    || mb_strlen($optionLabel) > self::LABEL_MAX_LENGTH) {
                    throw new InvalidArgumentException(sprintf(
                        'Option invalide pour le champ "%s".',
                        $name,
                    ));
                }
                $validatedOptions[$value] = $optionLabel;
            }
        } elseif ($options !== []) {
            throw new InvalidArgumentException(sprintf(
                'Le champ "%s" n’accepte pas d’options hors sélection.',
                $name,
            ));
        }

        if ($pattern !== null && ($pattern === '' || @preg_match($pattern, '') === false)) {
            throw new InvalidArgumentException(sprintf(
                'Expression de validation invalide pour le champ "%s".',
                $name,
            ));
        }

        $placeholder = trim($placeholder);
        $description = trim($description);

        if (mb_strlen($placeholder) > self::PLACEHOLDER_MAX_LENGTH
            || mb_strlen($description) > self::DESCRIPTION_MAX_LENGTH
            || preg_match('/[\x00-\x1f\x7f]/', $placeholder . $description) === 1) {
            throw new InvalidArgumentException(sprintf(
                'Aide invalide pour le champ "%s".',
                $name,
            ));
        }

        $this->name = $name;
        $this->label = $label;
        $this->type = $type;
        $this->required = $required;
        $this->maxLength = $maxLength;
        $this->options = $validatedOptions;
        $this->pattern = $pattern;
        $this->placeholder = $placeholder;
        $this->description = $description;
    }

    public function isSecret(): bool
    {
        return $this->type === 'secret';
    }

    /**
     * Valide et normalise une valeur soumise.
     *
     * @throws InvalidArgumentException
     */
    public function normalise(mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException(sprintf('Valeur invalide pour le champ « %s ».', $this->label));
        }

        $text = trim((string) $value);

        if ($text === '') {
            if ($this->required) {
                throw new InvalidArgumentException(sprintf('Le champ « %s » est requis.', $this->label));
            }

            return '';
        }

        if (mb_strlen($text) > $this->maxLength) {
            throw new InvalidArgumentException(sprintf(
                'Le champ « %s » dépasse %d caractères.',
                $this->label,
                $this->maxLength,
            ));
        }

        if (preg_match('/[\x00-\x1f\x7f]/', $text) === 1) {
            throw new InvalidArgumentException(sprintf(
                'Le champ « %s » contient un caractère interdit.',
                $this->label,
            ));
        }

        if ($this->type === 'url') {
            $parts = parse_url($text);

            if (filter_var($text, FILTER_VALIDATE_URL) === false
                || !is_array($parts)
                || ($parts['scheme'] ?? '') !== 'https'
                || ($parts['host'] ?? '') === ''
                || ($parts['user'] ?? null) !== null
                || ($parts['pass'] ?? null) !== null) {
                throw new InvalidArgumentException(sprintf(
                    'Le champ « %s » doit être une URL HTTPS valide.',
                    $this->label,
                ));
            }
        }

        if ($this->type === 'number' && preg_match('/\A-?[0-9]{1,18}\z/', $text) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Le champ « %s » doit être un nombre.',
                $this->label,
            ));
        }

        if ($this->type === 'select' && !array_key_exists($text, $this->options)) {
            throw new InvalidArgumentException(sprintf(
                'La valeur du champ « %s » n’est pas autorisée.',
                $this->label,
            ));
        }

        if ($this->pattern !== null && preg_match($this->pattern, $text) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Le format du champ « %s » est invalide.',
                $this->label,
            ));
        }

        return $text;
    }

    /**
     * Description publique du champ, sans valeur ni expression de validation.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'type' => $this->type,
            'required' => $this->required,
            'maxLength' => $this->maxLength,
            'options' => $this->options,
            'placeholder' => $this->placeholder,
            'description' => $this->description,
            'secret' => $this->isSecret(),
        ];
    }
}
