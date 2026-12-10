<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dataset;

use YTassy\Tycms\Exceptions\TechException;

/**
 * Colonne exposée par un dataset.
 *
 * Le nom technique suit les règles d’un identifiant SQL simple. Le libellé est
 * destiné aux éditeurs de graphiques ; il peut rester en français.
 */
final class DatasetColumn
{
    public const TYPE_STRING = 'string';
    public const TYPE_NUMBER = 'number';
    public const TYPE_DATE = 'date';
    public const TYPE_DATETIME = 'datetime';
    public const TYPE_BOOLEAN = 'boolean';

    private const TYPES = [
        self::TYPE_STRING,
        self::TYPE_NUMBER,
        self::TYPE_DATE,
        self::TYPE_DATETIME,
        self::TYPE_BOOLEAN,
    ];

    private const NAME_PATTERN = '/\A[a-z][a-z0-9_]{0,63}\z/';

    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type = self::TYPE_STRING,
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new TechException('Nom de colonne de dataset invalide : ' . $name);
        }

        if (trim($label) === '') {
            throw new TechException('Le libellé de la colonne « ' . $name . ' » est obligatoire.');
        }

        if (!in_array($type, self::TYPES, true)) {
            throw new TechException('Type de colonne de dataset inconnu : ' . $type);
        }
    }

    /** @return array{name: string, label: string, type: string} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'type' => $this->type,
        ];
    }
}
