<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

/** Lecture d’une version publiée pour un hôte autorisé. */
interface FormVersions
{
    public function publishedVersion(int $formId): ?FormVersionView;

    /**
     * Lit une version précise d’une définition.
     *
     * Le service contrôle seulement l’appartenance de la version à la
     * définition. L’hôte reste responsable de l’ACL et du cycle de vie.
     */
    public function version(int $formId, int $versionId): ?FormVersionView;
}
