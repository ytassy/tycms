<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Views;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseView;

/**
 * Page leçon publique.
 *
 * Le titre et le fil d'Ariane viennent du contrôleur. La vue rend le contenu,
 * la barre d'outils, le portail d'acceptation et la barre latérale du cours.
 */
class LessonPage extends BaseView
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
