<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Views;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseView;

/**
 * Fiche cours publique.
 *
 * Le titre et le fil d'Ariane sont fournis par le contrôleur ; la vue ne rend
 * que le corps du cours. Les textes proviennent du WF et sont déjà projetés
 * dans la langue du Space.
 */
class CoursePage extends BaseView
{
    /** @var array<string,mixed> */
    protected array $data;

    /** @param array<string,mixed> $data */
    public function __construct(BaseApplicationItem $app, array $data)
    {
        parent::__construct($app);

        $this->data = $data;
    }
}
