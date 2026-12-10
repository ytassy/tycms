<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

/**
 * Paragraphe statique en texte riche.
 *
 * Le HTML est purifié par le validateur à l'enregistrement et par le projecteur
 * au rendu ; le navigateur ne reçoit jamais le contenu brut.
 */
final class StaticHtmlType extends AbstractQuestionType
{
    public function getDefaultConfig(): array
    {
        return [];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, [], 'config');

        return [];
    }
}
