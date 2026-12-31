<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsAdminApiController;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsOrdersApiController;
use YTassy\Tycms\Plugins\Lms\WF\WFLmsCatalogue;
use YTassy\Tycms\Plugins\Lms\WF\WFLmsOrders;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/**
 * Forme des réponses de liste.
 *
 * `ApiResponse` ajoute ses méta-données au tableau : une liste renvoyée
 * directement devient un objet JSON et le navigateur la refuse. Ces listes
 * sont donc toujours enveloppées dans `items`.
 */
final class LmsListApiShapeTest extends FrameworkTestCase
{
    public function testAcceptancesAreReturnedInAnItemsKey(): void
    {
        $catalogue = $this->createMock(WFLmsCatalogue::class);
        $catalogue->method('acceptances')->willReturn([
            ['id' => 8, 'user' => 'Cli Ent', 'email' => 'client@example.test'],
        ]);

        $app = $this->createApplication();
        $controller = new LmsAdminApiControllerStub($app);
        $controller->services = [WFLmsCatalogue::class => $catalogue];
        $this->installExtensionServices($app, $controller->services);

        $payload = json_decode($controller->acceptances()->body, true);

        self::assertIsArray($payload);
        self::assertFalse(array_is_list($payload), 'La réponse doit rester un objet JSON.');
        self::assertSame(8, $payload['items'][0]['id']);
    }

    public function testOrderListsAreReturnedInAnItemsKey(): void
    {
        $orders = $this->createMock(WFLmsOrders::class);
        $orders->method('listOrders')->willReturn([['id' => 12, 'status' => 'paid']]);

        $app = $this->createApplication();
        $controller = new LmsOrdersApiControllerStub($app);
        $controller->services = [WFLmsOrders::class => $orders];
        $this->installExtensionServices($app, $controller->services);

        $payload = json_decode($controller->list()->body, true);

        self::assertFalse(array_is_list($payload), 'La réponse doit rester un objet JSON.');
        self::assertSame('paid', $payload['items'][0]['status']);
    }
}

/** Stub du contrôleur d'administration : seule la dépendance partagée change. */
final class LmsAdminApiControllerStub extends LmsAdminApiController
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }
}

/** Stub du contrôleur des commandes. */
final class LmsOrdersApiControllerStub extends LmsOrdersApiController
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }
}
