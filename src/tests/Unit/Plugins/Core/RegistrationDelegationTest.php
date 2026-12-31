<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\RoleAdminHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\UserGroupAdminHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\FormsHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Models\AclRole;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\CoreExts\Core\Models\UserGroup;
use YTassy\Tycms\CoreExts\Core\WF\WFSpace;
use YTassy\Tycms\Lib\Forms\Form;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

#[Group('SEC-015')]
final class RegistrationDelegationTest extends FrameworkTestCase
{
    private const PERMISSION = 'plg_automation__PUBLISH';

    #[DataProvider('automaticSettings')]
    public function testNewAttributionsRequireThePermissionOnTheRealReceivingSpace(string $key, mixed $submitted): void
    {
        // L'administrateur possède la permission sur le Space d'inscription.
        // Le rôle ou le parent du groupe la transmet sur le Space 2.
        $allowedOnTarget = false;
        [$workflow, $space] = $this->workflow(static function () use (&$allowedOnTarget): bool {
            return $allowedOnTarget;
        });
        $normalize = new ReflectionMethod(WFSpace::class, 'normalizeSpaceData');

        try {
            $normalize->invoke($workflow, (object) [$key => $submitted], $space, true);
            self::fail('L’attribution doit exiger les permissions sur son Space cible.');
        } catch (ExceptionResponse $exception) {
            $response = json_decode($exception->response->body, true, flags: JSON_THROW_ON_ERROR);
            self::assertStringContainsString('attribuer automatiquement', $response['message']);
        }

        $allowedOnTarget = true;
        $saved = $normalize->invoke($workflow, (object) [$key => $submitted], $space, true);
        self::assertSame(is_object($submitted) ? [2 => [40]] : [41], $saved->params[$key]);
    }

    public static function automaticSettings(): iterable
    {
        yield 'rôles à l’inscription' => ['registration_roles', (object) ['space_2' => [40]]];
        yield 'rôles utilisateur' => ['user_roles', (object) ['space_2' => [40]]];
        yield 'groupes à l’inscription' => ['registration_groups', [41]];
        yield 'groupes utilisateur' => ['user_groups', [41]];
    }

    public function testOmittedOrUnchangedSettingsKeepTheirExistingValues(): void
    {
        [$workflow, $space] = $this->workflow(static fn (): bool => false);
        $space->params['registration_roles'] = (object) ['2' => [40]];
        $space->params['user_groups'] = [41];
        $normalize = new ReflectionMethod(WFSpace::class, 'normalizeSpaceData');

        $saved = $normalize->invoke($workflow, (object) ['user_groups' => [41]], $space, true);

        self::assertSame([2 => [40]], $saved->params['registration_roles']);
        self::assertSame([41], $saved->params['user_groups']);
    }

    private function workflow(callable $allowedOnTarget): array
    {
        $app = $this->createApplication();
        $space = new Space($app);
        $space->id = 1;
        $space->title = 'Racine de test';
        $space->medias_dir = 'root';
        $space->params = ['registration_auto_member_role' => true];

        $form = (new Form($app))->setId('core.test.registration-delegation');
        $form->addSection('sso', 'Inscription');
        foreach (['registration_roles', 'user_roles'] as $name) {
            $form->addField('sso', $name, 'core.json', ['schema' => [
                'type' => 'object',
                'properties' => ['space_2' => ['type' => 'array', 'items' => ['type' => 'integer']]],
                'additionalProperties' => false,
            ]]);
        }
        foreach (['registration_groups', 'user_groups'] as $name) {
            $form->addField('sso', $name, 'core.select', [
                'multiple' => true, 'options' => [['value' => 41, 'label' => 'Groupe de test']],
            ]);
        }
        $forms = $this->createStub(FormsHelper::class);
        $forms->method('getSpaceForm')->willReturn($form);

        $role = new AclRole($app);
        $role->type = 0;
        $role->space_id = 1;
        $roles = $this->createStub(RoleAdminHelper::class);
        $roles->method('getRole')->willReturn($role);
        $roles->method('getPermissions')->willReturn([self::PERMISSION]);

        $group = new UserGroup($app);
        $group->id = 41;
        $group->type = 0;
        $group->space_id = 1;
        $groups = $this->createStub(UserGroupAdminHelper::class);
        $groups->method('getGroup')->willReturn($group);
        $groups->method('getGroupPermissionsBySpace')->willReturn([41 => [2 => [self::PERMISSION]]]);

        $spaces = $this->createStub(SpaceHelper::class);
        $spaces->method('getSpaceIdsWithParents')->willReturn([2, 1]);
        $acl = $this->getMockBuilder(AclHelper::class)->disableOriginalConstructor()
            ->onlyMethods(['hasGlobalPermission', 'isRoot'])->getMock();
        $acl->method('isRoot')->willReturn(false);
        $acl->expects(self::atLeastOnce())->method('hasGlobalPermission')->willReturnCallback(
            static fn (string $permission, int $spaceId): bool =>
                $permission !== self::PERMISSION || $spaceId === 1 || $allowedOnTarget(),
        );

        new ReflectionProperty(Application::class, 'sharedExtensionsClasses')->setValue($app, [
            FormsHelper::class => $forms, RoleAdminHelper::class => $roles, UserGroupAdminHelper::class => $groups,
            SpaceHelper::class => $spaces, AclHelper::class => $acl,
        ]);

        return [new WFSpace($app), $space];
    }
}
