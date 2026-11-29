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
        self::assertNotEmpty($plugin->getMigrations());
        self::assertNull($plugin->getFrontendEntry());
        self::assertNotSame('', $plugin->getIconClass());

        // Le socle déclare l'API d'administration ; la soumission publique et
        // les autres points d'entrée arrivent avec leur lot.
        $controllers = $plugin->getControllers();
        self::assertCount(1, $controllers);
        self::assertInstanceOf(\YTassy\Tycms\CoreExts\Form\Controller\FormAdminController::class, $controllers[0]);
    }

    #[Test]
    public function permissionsAreRegisteredThroughTheCoreAclHook(): void
    {
        $plugin = new Plugin($this->createApplication());

        self::assertInstanceOf(Permissions::class, $plugin->coreOnRegisterAclPermissions());
    }

    #[Test]
    public function loadingRegistersTheNativeQuestionCatalogue(): void
    {
        $plugin = new Plugin($this->createApplication());
        self::assertNull($plugin->getQuestionTypeRegistry());

        $plugin->onAfterLoadExtensions();
        $registry = $plugin->getQuestionTypeRegistry();

        self::assertNotNull($registry);
        self::assertCount(11, $registry->definitions());
        self::assertSame('plg_form', $registry->ownerOf('form.question.text'));
        self::assertSame('plg_form', $registry->ownerOf('form.technical.submit'));
    }
}
