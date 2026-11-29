<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\Permissions;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class FormPluginTest extends FrameworkTestCase
{
    #[Test]
    public function skeletonExposesCoreMetadataAndDeclaresItsSchema(): void
    {
        $plugin = new Plugin($this->createApplication());

        self::assertSame('Formulaires', $plugin->getName());
        self::assertSame(APP_VERSION, $plugin->getVersion());
        self::assertSame(['1.0.0'], $plugin->getMigrations());
        self::assertNull($plugin->getFrontendEntry());
        self::assertNotSame('', $plugin->getIconClass());

        // Le socle ne publie encore aucune route métier : les contrôleurs
        // arrivent avec le cycle administratif et la soumission publique.
        self::assertSame([], $plugin->getControllers());
    }

    #[Test]
    public function permissionsAreRegisteredThroughTheCoreAclHook(): void
    {
        $plugin = new Plugin($this->createApplication());

        self::assertInstanceOf(Permissions::class, $plugin->coreOnRegisterAclPermissions());
    }
}
