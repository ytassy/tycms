<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page;

/**
 * Balises de script globales fournies par une extension pour une page publique.
 *
 * La template principale collecte les balises des extensions chargées et les
 * insère avant la fermeture du body. Le contrat évite que la template connaisse
 * une extension précise. Le fournisseur reste responsable de l'échappement de
 * ses valeurs dynamiques et ne doit jamais y placer de contenu utilisateur brut.
 */
interface IPageScriptProvider
{
    /**
     * Balises HTML à insérer dans le document, ou chaîne vide.
     *
     * Le retour est déjà échappé par l'extension. La CSP de la réponse
     * s'applique normalement.
     */
    public function corePageScriptTags(): string;
}
