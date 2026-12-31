<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template;

use YTassy\Tycms\Response\RedirectResponse;

/**
 * Élément d'un fil d'Ariane transmis par un contrôleur à la template.
 *
 * Le libellé reste du texte brut : le renderer l'échappe. Une URL absente
 * désigne un élément non cliquable ; le dernier élément est toujours rendu
 * comme la page courante, avec ou sans URL.
 */
final readonly class BreadcrumbItem
{
    public string $label;

    public ?string $url;

    public function __construct(string $label, ?string $url = null)
    {
        $label = trim($label);

        if ($label === '' || mb_strlen($label) > 200) {
            throw new \InvalidArgumentException('Libellé de fil d’Ariane invalide.');
        }

        // Une destination interne ne doit jamais devenir un autre hôte ni une
        // valeur interprétable par le navigateur.
        if ($url !== null && ($url === '' || mb_strlen($url) > 2000 || !RedirectResponse::isInternalUrl($url))) {
            throw new \InvalidArgumentException('URL de fil d’Ariane invalide.');
        }

        $this->label = $label;
        $this->url = $url;
    }
}
