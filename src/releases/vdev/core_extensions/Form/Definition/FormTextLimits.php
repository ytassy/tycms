<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Definition;

/**
 * Bornes des textes éditoriaux d'un contenu de version.
 *
 * Une seule source pour le validateur, les types et l'éditeur : une limite
 * affichée par l'interface doit être celle réellement appliquée au serveur.
 */
final class FormTextLimits
{
    /** Intitulé d'une question, libellé d'option ou de bouton. */
    public const LABEL = 500;

    /** Titre d'une page ou d'une section. */
    public const TITLE = 500;

    /** Aide contextuelle d'une question. */
    public const HELP = 5_000;

    /** Texte d'invite d'un champ. */
    public const PLACEHOLDER = 255;

    /** Texte statique d'un titre ou d'un paragraphe. */
    public const CONTENT = 20_000;

    /** Message de succès et libellés de navigation. */
    public const MESSAGE = 2_000;
}
