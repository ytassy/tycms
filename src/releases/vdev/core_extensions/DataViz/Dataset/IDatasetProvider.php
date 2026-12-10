<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dataset;

/**
 * Fournisseur de datasets d’une extension.
 *
 * Le registre associe chaque dataset à l’identifiant réel de l’extension qui
 * l’a déclaré. Aucune requête métier n’est exécutée pendant la collecte.
 */
interface IDatasetProvider
{
    /** @return list<DatasetDefinition> */
    public function datavizDatasets(): array;
}
