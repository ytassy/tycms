<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question;

/**
 * Mode d'utilisation du renderer.
 *
 * Le mode décide seulement de ce que l'interface autorise ; il ne remplace
 * jamais une ACL ni une validation serveur.
 */
enum FormRendererMode: string
{
    case CREATE = 'create';
    case EDIT = 'edit';
    case PREVIEW = 'preview';
    case READONLY = 'readonly';

    /** Le mode autorise-t-il une saisie utilisateur ? */
    public function isEditable(): bool
    {
        return $this === self::CREATE || $this === self::EDIT;
    }

    /** Le mode est-il un aperçu sans soumission réelle ? */
    public function isPreview(): bool
    {
        return $this === self::PREVIEW;
    }
}
