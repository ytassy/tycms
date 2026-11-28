<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use YTassy\Tycms\CoreExts\MainTemplate\Config;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class MainTemplateConfigFormTest extends FrameworkTestCase
{
    public function testNotificationsSectionPlacesPreferencesMenuItemAboveBellIcon(): void
    {
        $form = (new Config($this->createApplication()))->getConfigForm();
        self::assertNotNull($form);

        $section = null;
        foreach ($form->getDefinition()['sections'] as $candidate) {
            if ($candidate['id'] === 'notifications') {
                $section = $candidate;
                break;
            }
        }

        self::assertNotNull($section);
        self::assertSame(
            ['notification_bell_enabled', 'notification_preferences_menu_item_id', 'notification_bell_icon'],
            array_column($section['fields'], 'name'),
        );
        self::assertSame('catalog.core_menu_item', $section['fields'][1]['type']);
        self::assertNull($section['fields'][1]['default']);
    }
}
