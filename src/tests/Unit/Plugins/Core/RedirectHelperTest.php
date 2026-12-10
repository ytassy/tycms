<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use YTassy\Tycms\CoreExts\Core\Helper\Redirect\RedirectHelper;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class RedirectHelperTest extends FrameworkTestCase
{
    public function testSourceIsExactAndKeepsTheQuery(): void
    {
        $helper = new RedirectHelper($this->createApplication());

        self::assertSame('/ancienne-url?param=1', $helper->normalizeSource('/ancienne-url?param=1'));
        self::assertSame(hash('sha256', '/ancienne-url?param=1'), $helper->sourceHash('/ancienne-url?param=1'));
    }

    public function testSourceMustBeAnInternalPathWithoutControlCharacters(): void
    {
        $helper = new RedirectHelper($this->createApplication());

        foreach (['', 'https://example.test', '//example.test', '/ok#fragment', '/ok\\bad', "/ok\nbad", '/ok space'] as $source) {
            try {
                $helper->normalizeSource($source);
                self::fail('Source acceptée : ' . $source);
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testTargetMustStayInternalWithoutParentSegments(): void
    {
        $helper = new RedirectHelper($this->createApplication());

        self::assertSame('/fr/nouvelle-url', $helper->normalizeTarget('/fr/nouvelle-url'));

        foreach (['', 'https://example.test', '//example.test', '/fr/../admin', '/fr/%2e%2e/admin', '/fr/%0d%0a', "/fr/\n"] as $target) {
            try {
                $helper->normalizeTarget($target);
                self::fail('Destination acceptée : ' . $target);
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testOnlyPermanentAndTemporaryCodesAreAccepted(): void
    {
        $helper = new RedirectHelper($this->createApplication());

        self::assertSame(301, $helper->normalizeStatus(301));
        self::assertSame(302, $helper->normalizeStatus(302));

        $this->expectException(\InvalidArgumentException::class);
        $helper->normalizeStatus(303);
    }

    public function testSourceUsesTheRawUriAndFallsBackToTheQueryArray(): void
    {
        $helper = new RedirectHelper($this->createApplication());

        self::assertSame('/old?x=1&y=2', $helper->sourceFromRequest(new Request(uri: '/old?x=1&y=2')));
        self::assertSame('/old?x=1', $helper->sourceFromRequest(new Request(uri: '/old', query: ['x' => '1'])));
        self::assertSame('/', $helper->sourceFromRequest(new Request(uri: '')));
    }
}
