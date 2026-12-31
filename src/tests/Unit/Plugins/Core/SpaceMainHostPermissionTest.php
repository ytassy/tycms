<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Forms\FormTypesHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\FormsHelper;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\Lib\Forms\Form;
use YTassy\Tycms\Lib\Forms\FormFactory;
use YTassy\Tycms\Lib\Forms\FormFieldType;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/**
 * Le domaine principal construit les liens des e-mails, dont celui de
 * récupération d'un compte global : un administrateur de Space délégué ne doit
 * ni le voir ni l'imposer.
 */
final class SpaceMainHostPermissionTest extends FrameworkTestCase
{
    public function testMainHostIsOnlyOfferedToRoot(): void
    {
        // Un administrateur délégué garde la section SMTP, sans le domaine principal.
        $admin = $this->spaceForm(root: false);
        $submission = $admin->getSubmissionSchema();
        self::assertArrayNotHasKey('main_host', $submission['properties']);
        self::assertArrayHasKey('title', $submission['properties']);
        self::assertArrayHasKey('mail_smtp_host', $submission['properties']);

        $values = $admin->getDefaultValues();
        $values['title'] = 'Espace de test';
        $values['main_host'] = 'pirate.example.test';
        $result = $admin->validateSubmittedValues((object) $values);
        self::assertFalse($result->isValid());
        self::assertContains('/main_host', array_map(
            static fn ($error) => $error->path,
            array_filter($result->getErrors(), static fn ($error) => $error->keyword === 'additionalProperties'),
        ));

        // ROOT retrouve le champ et peut l'enregistrer.
        $root = $this->spaceForm(root: true);
        self::assertArrayHasKey('main_host', $root->getSubmissionSchema()['properties']);
        $values = $root->getDefaultValues();
        $values['title'] = 'Espace de test';
        $values['main_host'] = 'site.example.test';
        self::assertTrue($root->validateSubmittedValues((object) $values)->isValid());
    }

    public function testMailSectionPointsToTheRecoveryChannel(): void
    {
        // Un administrateur délégué configure le SMTP du site : la note doit lui
        // rappeler que la récupération possède son propre canal dans Core.
        $mail = $this->section($this->spaceForm(root: false), 'mail');
        $notes = array_filter(
            $mail['fields'],
            static fn (array $field): bool => ($field['type'] ?? '') === 'core.note',
        );
        self::assertCount(1, $notes);
        self::assertStringContainsString('Récupération des comptes', reset($notes)['description']);
    }

    private function spaceForm(bool $root): Form
    {
        $app = $this->createApplication();
        $factory = $app->getOrAddSharedExtensionsClass(FormFactory::class);
        (new FormTypesHelper($app))->registerRichTextFieldType();
        $factory->registerType(new FormFieldType('core.media_file', 'forms/media-file',
            implicitDefault: '', valueSchema: ['type' => 'string']));
        $factory->registerType(new FormFieldType(
            'core.timezone', 'forms/select', acceptsOptions: true,
            implicitDefault: 'Europe/Paris', defaultOptions: ['Europe/Paris' => 'Europe/Paris']
        ));

        // ROOT et SPACE_ADMIN sur le Space 2 suivent le scénario délégué.
        $acl = $this->createStub(AclHelper::class);
        $acl->method('isRoot')->willReturn($root);
        $acl->method('hasGlobalPermission')->willReturnCallback(
            static fn (string $permission, int $spaceId): bool => $spaceId === 2
                || ($root && $permission === Permissions::ROOT && $spaceId === 1),
        );
        new ReflectionProperty(Application::class, 'sharedExtensionsClasses')->setValue($app, [
            FormFactory::class => $factory, AclHelper::class => $acl,
        ]);

        $space = new Space($app);
        $space->id = 2;
        $space->parent_id = 1;
        $space->template = 'Main';
        $space->medias_dir = 'space-test';
        $space->hosts = [];
        $space->title = 'Espace de test';
        $space->params = [];

        return (new FormsHelper($app))->getSpaceForm($space, false, true);
    }

    private function section(Form $form, string $id): array
    {
        foreach ($form->getDefinition()['sections'] as $section) {
            if ($section['id'] === $id) {
                return $section;
            }
        }

        self::fail('Section absente du formulaire : ' . $id);
    }
}
