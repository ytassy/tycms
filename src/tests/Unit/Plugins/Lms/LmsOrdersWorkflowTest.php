<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsCatalogueHelper;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsOrderHelper;
use YTassy\Tycms\Plugins\Lms\Models\LmsCourse;
use YTassy\Tycms\Plugins\Lms\Models\LmsOrder;
use YTassy\Tycms\Plugins\Lms\Permissions;
use YTassy\Tycms\Plugins\Lms\WF\WFLmsOrders;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/** Commandes LMS (lot 4). */
final class LmsOrdersWorkflowTest extends FrameworkTestCase
{
    public function testAnOrderNeedsTheOrdersPermission(): void
    {
        $order = $this->createMock(LmsOrderHelper::class);
        $order->expects(self::never())->method('createOrder');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($order, allowed: [Permissions::VIEW])
            ->create((object) ['courseId' => 4, 'account' => 'client@example.test']);
    }

    public function testAManualOrderGrantsPermanentAccess(): void
    {
        $order = $this->createMock(LmsOrderHelper::class);
        $order->expects(self::once())->method('createOrder')->with(self::callback(
            static fn (array $values): bool => $values['status'] === 'paid'
                && $values['amount'] === 49.0
                && $values['currency'] === 'EUR'
                && $values['user_id'] === 7
                && $values['space_id'] === 1,
        ), self::anything())->willReturn($this->order());
        $order->method('ordersForSpace')->willReturn([$this->orderRow()]);

        $result = $this->workflow($order)->create((object) [
            'courseId' => 4,
            'account' => 'client@example.test',
            'amount' => 49,
        ]);

        self::assertSame(12, $result['id']);
        self::assertSame('paid', $result['item']['status']);
    }

    public function testASecondPaidOrderIsRefused(): void
    {
        $order = $this->createMock(LmsOrderHelper::class);
        $order->method('paidOrderFor')->willReturn((object) ['id' => 3]);
        $order->expects(self::never())->method('createOrder');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($order)->create((object) ['courseId' => 4, 'account' => '7']);
    }

    public function testAnUnknownAccountIsRefused(): void
    {
        $order = $this->createMock(LmsOrderHelper::class);
        $order->method('findUser')->willReturn(null);
        $order->expects(self::never())->method('createOrder');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($order)->create((object) ['courseId' => 4, 'account' => 'inconnu@example.test']);
    }

    public function testAStatusChangeIsBoundedToKnownStatuses(): void
    {
        $order = $this->createMock(LmsOrderHelper::class);
        $order->expects(self::never())->method('updateStatus');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($order)->setStatus(12, 'gift');
    }

    public function testARefundChangesTheStatusWithoutDeletingTheOrder(): void
    {
        $refunded = $this->order(status: 'refunded');

        $order = $this->createMock(LmsOrderHelper::class);
        $order->method('findOrder')->with(12, 1)->willReturn($refunded);
        $order->expects(self::once())->method('updateStatus')->with($refunded, 'refunded', 5)->willReturn($refunded);
        $order->method('ordersForSpace')->willReturn([$this->orderRow(['status' => 'refunded'])]);

        $result = $this->workflow($order)->setStatus(12, 'refunded');

        self::assertSame('refunded', $result['item']['status']);
    }

    // ---------------------------------------------------------------------
    // Constructeurs de test
    // ---------------------------------------------------------------------

    /** @param list<string> $allowed */
    private function workflow(LmsOrderHelper $order, array $allowed = [Permissions::ORDERS]): WFLmsOrdersStub
    {
        $app = $this->createApplication();

        $session = $this->createMock(Session::class);
        $session->method('getUserId')->willReturn(5);
        (new ReflectionProperty(Application::class, 'session'))->setValue($app, $session);

        $space = new Space($app);
        $space->id = 1;
        $space->title = 'Espace';

        $spaces = $this->createMock(SpaceHelper::class);
        $spaces->method('getCurrentSpace')->willReturn($space);

        $acl = $this->createMock(AclHelper::class);
        $acl->method('hasGlobalPermission')->willReturnCallback(
            static fn (string $permission): bool => in_array($permission, $allowed, true),
        );

        $catalogue = $this->createMock(LmsCatalogueHelper::class);
        $catalogue->method('findCourse')->with(4, 1)->willReturn($this->course());

        $order->method('findUser')->willReturn((object) ['id' => 7, 'email' => 'client@example.test']);

        $workflow = new WFLmsOrdersStub($app);
        $workflow->services = [
            LmsOrderHelper::class => $order,
            LmsCatalogueHelper::class => $catalogue,
            SpaceHelper::class => $spaces,
            AclHelper::class => $acl,
        ];
        $this->installExtensionServices($app, $workflow->services);

        return $workflow;
    }

    private function course(): LmsCourse
    {
        $course = new LmsCourse($this->createApplication());
        $course->id = 4;
        $course->space_id = 1;
        $course->title = ['fr' => 'Cours payant'];
        $course->slug = 'cours-payant';
        $course->short_description = null;
        $course->description = null;
        $course->image = null;
        $course->video_url = null;
        $course->price = 49.0;
        $course->sale_price = null;
        $course->currency = 'EUR';
        $course->featured = false;
        $course->published = true;
        $course->ordering = 0;

        return $course;
    }

    private function order(string $status = 'paid'): LmsOrder
    {
        $order = new LmsOrder($this->createApplication());
        $order->id = 12;
        $order->space_id = 1;
        $order->user_id = 7;
        $order->buyer_email = 'client@example.test';
        $order->course_id = 4;
        $order->status = $status;
        $order->amount = 49.0;
        $order->currency = 'EUR';
        $order->note = null;

        return $order;
    }

    /** @param array<string,mixed> $values */
    private function orderRow(array $values = []): object
    {
        return (object) [
            'id' => 12,
            'course_id' => 4,
            'course_title' => '{"fr":"Cours payant"}',
            'user_id' => 7,
            'first_name' => 'Cli',
            'last_name' => 'Ent',
            'email' => 'client@example.test',
            'buyer_email' => null,
            'status' => $values['status'] ?? 'paid',
            'amount' => 49.0,
            'currency' => 'EUR',
            'note' => null,
            'paid_at' => '2026-12-08 10:00:00',
            'access_until' => null,
            'created' => '2026-12-08 10:00:00',
        ];
    }
}

/** Stub de WF : seules les dépendances partagées changent. */
final class WFLmsOrdersStub extends WFLmsOrders
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }
}
