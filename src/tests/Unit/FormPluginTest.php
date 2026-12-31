<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\Form\PageComponents\UserForm;
use YTassy\Tycms\CoreExts\Form\Permissions;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationActionRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationTriggerRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationProvider;
use YTassy\Tycms\CoreExts\Automation\Language\LanguageVersion;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinitionRegistry;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\IEventProvider;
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

        // L'API d'administration et la soumission publique sont branchées.
        $controllers = $plugin->getControllers();
        self::assertCount(3, $controllers);
        self::assertInstanceOf(\YTassy\Tycms\CoreExts\Form\Controller\FormAdminController::class, $controllers[0]);
        self::assertInstanceOf(\YTassy\Tycms\CoreExts\Form\Controller\FormResponseAdminController::class, $controllers[1]);
        self::assertInstanceOf(\YTassy\Tycms\CoreExts\Form\Controller\FormSubmissionController::class, $controllers[2]);
        self::assertSame(['1.0.0', '1.0.1', '1.0.2'], $plugin->getMigrations());
    }

    #[Test]
    public function formAutomationTriggerAndActionsAreDeclared(): void
    {
        $app = $this->createApplication();
        $plugin = new Plugin($app);
        self::assertInstanceOf(IAutomationProvider::class, $plugin);

        $actions = new AutomationActionRegistry($app);
        $actions->registerProvider('plg_form', $plugin);
        self::assertNotNull($actions->find('form::getAnswer'));
        self::assertNotNull($actions->find('form::getAnswers'));

        $v1Actions = new AutomationActionRegistry($app, LanguageVersion::V1);
        $v1Actions->registerProvider('plg_form', $plugin);
        self::assertFalse($v1Actions->has('form::getAnswer'));

        $triggers = new AutomationTriggerRegistry($app);
        $triggers->registerProvider('plg_form', $plugin);
        self::assertNotNull($triggers->find('form.response.submitted'));
    }

    #[Test]
    public function formBusinessEventsAreDeclared(): void
    {
        $app = $this->createApplication();
        $plugin = new Plugin($app);
        self::assertInstanceOf(IEventProvider::class, $plugin);

        $registry = new EventDefinitionRegistry($app);
        $plugin->coreOnRegisterEventTypes($registry);

        foreach ([
            'form.definition.created',
            'form.definition.published',
            'form.definition.archived',
            'form.response.submitted',
            'form.response.updated',
            'form.response.deleted',
        ] as $id) {
            self::assertNotNull($registry->get($id), $id);
        }

        $event = $registry->get('form.response.submitted');
        self::assertTrue($event->notifiable);
        self::assertFalse($event->notifyActor);
        self::assertSame('Formulaires', $event->uiPreferencesGroup);
    }

    #[Test]
    public function thePageComponentIsDeclaredUnderItsOwner(): void
    {
        $app = $this->createApplication();
        $plugin = new Plugin($app);
        $registry = new PageComponentRegistry($app);

        $plugin->coreOnRegisterPageComponents($registry);

        self::assertSame(UserForm::class, $registry->get('form.user-form'));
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
        self::assertCount(25, $registry->definitions());
        self::assertSame('plg_form', $registry->ownerOf('form.question.text'));
        self::assertSame('plg_form', $registry->ownerOf('form.technical.submit'));
    }
}
