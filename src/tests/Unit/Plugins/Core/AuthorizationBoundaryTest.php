<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1\CoreExtensionServices;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\CoreServices;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Event\EventLogHelper;
use YTassy\Tycms\CoreExts\Core\WF\Admin\WFExtensions;
use YTassy\Tycms\CoreExts\Core\WF\Admin\WFExtensionSource;
use YTassy\Tycms\CoreExts\Core\WF\WFAdminJournal;
use YTassy\Tycms\CoreExts\Core\WF\WFJobs;
use YTassy\Tycms\CoreExts\Core\WF\WFServiceAccount;
use YTassy\Tycms\CoreExts\Form\Helper\FormDefinitionHelper;
use YTassy\Tycms\CoreExts\Form\Helper\FormResponseHelper;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\CoreExts\Form\Models\FormResponse;
use YTassy\Tycms\CoreExts\Form\WF\WFFormDefinition;
use YTassy\Tycms\CoreExts\Form\WF\WFFormResponse;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Exceptions\AccessDeniedException;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/** Refus métier vérifiés sans route, base réelle ni secret local. */
final class AuthorizationBoundaryTest extends FrameworkTestCase
{
    #[DataProvider('definitionOperations')]
    public function testFormDefinitionUsesTheStoredSpaceBeforeReadingContentOrWriting(string $method, array $arguments): void
    {
        $db = $this->createMock(Database::class);
        $app = $this->application($db, $this->aclForSpaceSeven());
        $definition = new FormDefinition($app);
        $definition->id = 41;
        $definition->space_id = 8;

        // Seule l'identité de la ressource peut être lue avant le refus.
        $db->expects(self::once())->method('selectOrmOneOrNull')
            ->with(FormDefinition::class, self::anything(), [41])->willReturn($definition);
        $db->expects(self::never())->method('execute');
        $db->expects(self::never())->method('select');

        $this->expectException(ExceptionResponse::class);
        (new WFFormDefinition($app))->{$method}(...$arguments);
    }

    public static function definitionOperations(): iterable
    {
        yield 'lecture' => ['getForm', [41]];
        yield 'brouillon avec Space forgé' => ['saveDraft', [41, ['space_id' => 7]]];
        yield 'copie de version' => ['createDraftFromPublished', [41]];
        yield 'préparation de publication' => ['preflight', [41]];
        yield 'publication' => ['publish', [41, str_repeat('0', 64)]];
        yield 'archivage' => ['archive', [41]];
    }

    #[DataProvider('responseOperations')]
    public function testResponseUsesTheStoredSpaceBeforeExposingAnswersOrWriting(string $method, array $arguments): void
    {
        $db = $this->createMock(Database::class);
        $app = $this->application($db, $this->aclForSpaceSeven());
        $response = new FormResponse($app);
        $response->id = 51;
        $response->space_id = 8;
        $response->answers = '{"private":"fixture"}';

        $db->expects(self::once())->method('selectOrmOneOrNull')
            ->with(FormResponse::class, self::anything(), [51])->willReturn($response);
        $db->expects(self::never())->method('execute');
        $db->expects(self::never())->method('select');

        $this->expectException(ExceptionResponse::class);
        (new WFFormResponse($app))->{$method}(...$arguments);
    }

    public static function responseOperations(): iterable
    {
        yield 'lecture' => ['read', [51]];
        yield 'modification' => ['update', [51, ['space_id' => 7]]];
        yield 'suppression' => ['delete', [51]];
    }

    public function testJournalDetailChecksTheStoredSpaceInsteadOfTheCurrentSpace(): void
    {
        $db = $this->createMock(Database::class);
        $app = $this->application($db, $this->aclForSpaceSeven());
        $db->expects(self::once())->method('selectOneOrNull')
            ->with(self::anything(), [61])
            ->willReturn((object) ['id' => 61, 'space_id' => 8, 'data' => '{"private":"fixture"}']);
        $db->expects(self::never())->method('execute');

        $this->expectException(ExceptionResponse::class);
        (new WFAdminJournal($app))->eventDetail(61);
    }

    public function testJournalDetailReturnsAnEntryFromAnAuthorizedSpace(): void
    {
        $db = $this->createMock(Database::class);
        $app = $this->application($db, $this->aclForSpaceSeven(7));
        $db->expects(self::once())->method('selectOneOrNull')->willReturn((object) [
            'id' => 61, 'space_id' => 7, 'event_type' => 'core.fixture',
            'category' => 'content', 'severity' => 'info', 'actor_id' => 42,
            'actor_type' => 'user', 'subject_type' => null, 'subject_id' => null,
            'data' => '{"fixture":true}', 'created_at' => '2026-01-01 00:00:00',
        ]);

        $result = (new WFAdminJournal($app))->eventDetail(61);

        self::assertSame(7, $result['space_id']);
        self::assertSame(['fixture' => true], $result['data']);
    }

    #[DataProvider('rootOperations')]
    public function testPrivilegedWorkflowRefusesDirectCallsWithoutRootBeforeAnyDatabaseAccess(
        string $workflow, string $method, array $arguments, string $exception,
    ): void {
        $db = $this->createMock(Database::class);
        $acl = $this->createMock(AclHelper::class);
        $acl->expects(self::once())->method('isRoot')->willReturn(false);
        $app = $this->application($db, $acl);

        // L'annotation du contrôleur ne doit pas être la seule protection.
        $db->expects(self::never())->method('execute');
        $db->expects(self::never())->method('select');
        $db->expects(self::never())->method('selectOneOrNull');
        $db->expects(self::never())->method('selectOrmOneOrNull');

        $this->expectException($exception);
        (new $workflow($app))->{$method}(...$arguments);
    }

    public static function rootOperations(): iterable
    {
        foreach ([['detail', [1]], ['retry', [1]], ['cancel', [1]], ['purge', [14]], ['run', []]] as [$method, $args]) {
            yield 'jobs/' . $method => [WFJobs::class, $method, $args, AccessDeniedException::class];
        }

        foreach ([['tokens', [1001]], ['createToken', [1001, 'fixture', 7, null]], ['revokeToken', [1]], ['delete', [1001]]] as [$method, $args]) {
            yield 'service/' . $method => [WFServiceAccount::class, $method, $args, ExceptionResponse::class];
        }

        foreach ([['list', []], ['save', [(object) []]], ['install', [(object) []]], ['update', [(object) []]],
            ['finalizeUpdate', [(object) []]], ['rollbackUpdate', [(object) []]]] as [$method, $args]) {
            yield 'sources/' . $method => [WFExtensionSource::class, $method, $args, AccessDeniedException::class];
        }

        foreach ([['getMigrationsStatus', []], ['getUpdatesStatus', []], ['uninstall', ['plg_fixture']],
            ['runMigrations', ['plg_fixture']]] as [$method, $args]) {
            yield 'extensions/' . $method => [WFExtensions::class, $method, $args, AccessDeniedException::class];
        }
    }

    /** Les droits du Space 7 ne doivent pas autoriser une ressource du Space 8. */
    private function aclForSpaceSeven(int $expectedResourceSpace = 8): AclHelper
    {
        $acl = $this->createMock(AclHelper::class);
        $acl->expects(self::atLeastOnce())->method('hasGlobalPermission')
            ->with(self::anything(), $expectedResourceSpace)
            ->willReturnCallback(static fn (string $permission, mixed $space): bool => $space === 7);

        return $acl;
    }

    private function application(Database $db, AclHelper $acl): Application
    {
        $app = $this->createStub(Application::class);
        $app->method('getConf')->willReturn(new \Configuration());
        $app->method('getDatabase')->willReturn($db);
        $services = new CoreExtensionServices($app);
        $app->method('getExtensionService')->willReturnCallback(
            static fn (string $contract): object => $contract === CoreServices::class
                ? $services
                : throw new \LogicException('Service d’extension inattendu : ' . $contract),
        );

        // Réutiliser les vrais helpers SQL ; seule la frontière de base est simulée.
        $app->method('getOrAddSharedExtensionsClass')->willReturnCallback(
            static function (string $class) use ($app, $acl): BaseApplicationItem {
                if ($class === AclHelper::class) {
                    return $acl;
                }

                if (in_array($class, [FormDefinitionHelper::class, FormResponseHelper::class, EventLogHelper::class], true)) {
                    return new $class($app);
                }

                throw new \LogicException('Un service sensible a été atteint avant le refus : ' . $class);
            },
        );

        return $app;
    }
}
