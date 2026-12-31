<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Extension\Api\CoreExtensionServices;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\ShortCodeHelper;
use YTassy\Tycms\CoreExts\Core\Plugin as CorePlugin;
use YTassy\Tycms\Exceptions\TechException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Acl;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\ExtensionServices;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Shortcodes;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitExtensionServices;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class ExtensionServicesTest extends FrameworkTestCase
{
    #[Test]
    public function boundContractIsResolvedAndSharedForTheApplication(): void
    {
        $app = $this->createApplication();
        $app->bindExtensionService(TestContract::class, TestService::class);

        $first = $app->getExtensionService(TestContract::class);
        $second = $app->getExtensionService(TestContract::class);

        self::assertInstanceOf(TestService::class, $first);
        self::assertSame($first, $second);
    }

    #[Test]
    public function unboundContractIsRefused(): void
    {
        $app = $this->createApplication();

        $this->expectException(TechException::class);
        $app->getExtensionService(TestContract::class);
    }

    #[Test]
    public function implementationMustImplementTheContract(): void
    {
        $app = $this->createApplication();

        $this->expectException(TechException::class);
        $app->bindExtensionService(TestContract::class, TestUnrelatedService::class);
    }

    #[Test]
    public function contractCannotBeBoundToItselfAsAClass(): void
    {
        $app = $this->createApplication();

        $this->expectException(TechException::class);
        $app->bindExtensionService(TestService::class, TestService::class);
    }

    #[Test]
    public function aContractCannotBeReboundToAnotherImplementation(): void
    {
        $app = $this->createApplication();
        $app->bindExtensionService(TestContract::class, TestService::class);

        $this->expectException(TechException::class);
        $app->bindExtensionService(TestContract::class, TestOtherService::class);
    }

    #[Test]
    public function extensionTraitResolvesTheBoundFacade(): void
    {
        $app = $this->createApplication();
        $app->bindExtensionService(ExtensionServices::class, CoreExtensionServices::class);
        $consumer = new TestConsumer($app);

        self::assertInstanceOf(CoreExtensionServices::class, $consumer->services());
        self::assertSame($consumer->services(), $app->getExtensionService(ExtensionServices::class));
    }

    #[Test]
    public function corePluginRegistersTheFacadeForInstalledExtensions(): void
    {
        $app = $this->createApplication();

        new CorePlugin($app);

        self::assertInstanceOf(CoreExtensionServices::class, $app->getExtensionService(ExtensionServices::class));
    }

    #[Test]
    public function exposedHelpersImplementTheirVersionedContracts(): void
    {
        self::assertTrue(is_subclass_of(AclHelper::class, Acl::class));
        self::assertTrue(is_subclass_of(ShortCodeHelper::class, Shortcodes::class));
    }
}

interface TestContract
{
}

final class TestService extends BaseApplicationItem implements TestContract
{
}

final class TestOtherService extends BaseApplicationItem implements TestContract
{
}

final class TestUnrelatedService extends BaseApplicationItem
{
}

final class TestConsumer extends BaseApplicationItem
{
    use TraitExtensionServices;

    public function services(): ExtensionServices
    {
        return $this->extensionServices;
    }
}
