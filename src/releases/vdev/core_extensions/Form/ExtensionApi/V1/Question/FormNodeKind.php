<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question;

/**
 * Kind d'un nœud du contenu d'une version.
 *
 * Une page contient des sections, une section contient des éléments. Seuls les
 * nœuds `question` alimentent les réponses ; les nœuds `static` et `technical`
 * n'en portent jamais.
 */
enum FormNodeKind: string
{
    case PAGE = 'page';
    case SECTION = 'section';
    case STATIC = 'static';
    case QUESTION = 'question';
    case TECHNICAL = 'technical';

    /** Un élément est un nœud placé dans une section. */
    public function isElement(): bool
    {
        return $this !== self::PAGE && $this !== self::SECTION;
    }
}
