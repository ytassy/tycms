<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question;

/**
 * Format du contenu éditorial d'un élément statique.
 *
 * `PLAIN` est échappé au rendu ; `HTML` est purifié avant l'écriture et avant
 * la projection, puis rendu avec `v-html`.
 */
enum FormContentFormat: string
{
    case PLAIN = 'plain';
    case HTML = 'html';
}
