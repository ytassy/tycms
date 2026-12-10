<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dataset;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\Exceptions\TechException;

/**
 * Registre des datasets fournis par les extensions chargées.
 *
 * Chaque définition reçoit un identifiant qualifié `<extension>.<dataset>`.
 * Le registre refuse les propriétaires invalides et les collisions : un
 * dataset ne peut pas usurper le nom d’un autre.
 */
final class DatasetRegistry extends BaseApplicationItem
{
    private const OWNER_PATTERN = '/\A(?:plg|mod|tpl)_[a-z][a-z0-9_]*\z/';

    /** @var array<string, DatasetDefinition> */
    private array $definitions = [];

    /** @var array<string, string> */
    private array $owners = [];

    public function registerProvider(string $ownerExtension, IDatasetProvider $provider): void
    {
        if (preg_match(self::OWNER_PATTERN, $ownerExtension) !== 1) {
            throw new TechException('Identifiant de fournisseur de dataset invalide : ' . $ownerExtension);
        }

        foreach ($provider->datavizDatasets() as $definition) {
            if (!$definition instanceof DatasetDefinition) {
                throw new TechException('Le fournisseur ' . $ownerExtension . ' a déclaré un dataset invalide.');
            }

            $id = $ownerExtension . '.' . $definition->id;

            if (isset($this->definitions[$id])) {
                throw new TechException('Dataset déjà enregistré : ' . $id);
            }

            $this->definitions[$id] = $definition;
            $this->owners[$id] = $ownerExtension;
        }
    }

    /** @return array<string, DatasetDefinition> */
    public function all(): array
    {
        return $this->definitions;
    }

    public function find(string $id): ?DatasetDefinition
    {
        return $this->definitions[$id] ?? null;
    }

    public function ownerOf(string $id): ?string
    {
        return $this->owners[$id] ?? null;
    }
}
