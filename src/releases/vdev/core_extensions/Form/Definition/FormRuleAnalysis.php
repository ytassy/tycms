<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Definition;

/**
 * Références extraites des règles d'un contenu de version.
 *
 * Cette analyse sert aux contrôles croisés de publication : une question lue
 * par une condition ne doit être ni contrôlée ni masquable, et la source d'une
 * copie doit rester visible et non calculée.
 *
 * @internal Utilitaire de validation, jamais persisté.
 */
final class FormRuleAnalysis
{
    /** @var array<string, true> */
    public array $visibilityTargets = [];

    /** @var array<string, true> */
    public array $valueTargets = [];

    /** @var array<string, true> */
    public array $copySources = [];

    /** @var array<string, list<string>> */
    public array $readQuestions = [];
}
