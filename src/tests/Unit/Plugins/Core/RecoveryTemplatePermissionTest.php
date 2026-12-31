<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use ReflectionMethod;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Mail\EmailTemplateDefinition;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\EmailTemplateHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\EmailTemplateRegistry;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\CoreExts\Core\Plugin;
use YTassy\Tycms\CoreExts\Core\WF\WFEmailTemplate;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/**
 * Le modèle de récupération contient le lien d'un compte global : sa surcharge
 * reste réservée à ROOT même quand le Space est administré localement.
 */
final class RecoveryTemplatePermissionTest extends FrameworkTestCase
{
    private const KEY = 'plg_core__password_reset';

    public function testTheRecoveryTemplateCanOnlyBeOverriddenByRoot(): void
    {
        $editable = new ReflectionMethod(WFEmailTemplate::class, 'editableEntry');

        $this->expectException(ExceptionResponse::class);
        $editable->invoke($this->workflow(root: false), 2, self::KEY);
    }

    public function testRootCanOverrideTheRecoveryTemplate(): void
    {
        $entry = (new ReflectionMethod(WFEmailTemplate::class, 'editableEntry'))
            ->invoke($this->workflow(root: true), 2, self::KEY);
        self::assertSame('password_reset', $entry['definition']->id);
        self::assertTrue($entry['definition']->rootOnly);
    }

    public function testTheInterfaceLocksTheRecoveryTemplateWithoutRoot(): void
    {
        // Même contrat que describe() : le droit d'édition seul ne suffit pas.
        $canCustomize = new ReflectionMethod(WFEmailTemplate::class, 'canCustomize');
        self::assertFalse($canCustomize->invoke($this->workflow(root: false), true, true));
        self::assertTrue($canCustomize->invoke($this->workflow(root: true), true, true));
        self::assertFalse($canCustomize->invoke($this->workflow(root: true), false, true));
    }

    private function workflow(bool $root): WFEmailTemplate
    {
        $app = $this->createApplication();
        $acl = $this->createStub(AclHelper::class);
        $acl->method('isRoot')->willReturn($root);
        $acl->method('hasGlobalPermission')->willReturnCallback(
            static fn (string $permission, int $spaceId): bool =>
                $permission === Permissions::EMAIL_TEMPLATE_EDIT && $spaceId === 2,
        );

        $registry = new EmailTemplateRegistry($app);
        $registry->register('plg_core', $this->definition($app));

        $space = new Space($app);
        $space->id = 2;
        $space->parent_id = 1;
        $space->title = 'Espace de test';
        $space->params = [];
        $spaces = $this->createStub(SpaceHelper::class);
        $spaces->method('getAllSpacesByIds')->willReturn([2 => $space]);

        new ReflectionProperty(Application::class, 'sharedExtensionsClasses')->setValue($app, [
            AclHelper::class => $acl,
            SpaceHelper::class => $spaces,
            EmailTemplateRegistry::class => $registry,
            EmailTemplateHelper::class => new EmailTemplateHelper($app),
        ]);

        return new WFEmailTemplate($app);
    }

    private function definition(Application $app): EmailTemplateDefinition
    {
        foreach ((new Plugin($app))->emailTemplates() as $definition) {
            if ($definition->id === 'password_reset') {
                return $definition;
            }
        }

        self::fail('Le modèle de récupération doit être livré par Core.');
    }
}
