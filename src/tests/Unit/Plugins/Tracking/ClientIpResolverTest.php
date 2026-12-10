<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Tracking;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Tracking\Privacy\ClientIpResolver;
use YTassy\Tycms\Request\Request;

final class ClientIpResolverTest extends TestCase
{
    #[Test]
    public function remoteModeUsesTheDirectAddress(): void
    {
        $resolver = new ClientIpResolver();

        self::assertSame('203.0.113.10', $resolver->resolve(
            $this->request('203.0.113.10', ['CF-Connecting-IP' => '198.51.100.5']),
            ['ip_source' => 'remote', 'trusted_proxies' => []],
        ));
    }

    #[Test]
    public function cloudflareModeUsesTheHeaderWhenValid(): void
    {
        $resolver = new ClientIpResolver();

        self::assertSame('198.51.100.5', $resolver->resolve(
            $this->request('203.0.113.10', ['CF-Connecting-IP' => '198.51.100.5']),
            ['ip_source' => 'cloudflare', 'trusted_proxies' => []],
        ));
    }

    #[Test]
    public function cloudflareModeFallsBackToRemoteWhenHeaderIsInvalid(): void
    {
        $resolver = new ClientIpResolver();

        self::assertSame('203.0.113.10', $resolver->resolve(
            $this->request('203.0.113.10', ['CF-Connecting-IP' => 'not-an-ip']),
            ['ip_source' => 'cloudflare', 'trusted_proxies' => []],
        ));
    }

    #[Test]
    public function xForwardedForRequiresATrustedDirectProxy(): void
    {
        $resolver = new ClientIpResolver();

        self::assertSame('192.0.2.20', $resolver->resolve(
            $this->request('192.0.2.20', ['X-Forwarded-For' => '198.51.100.5']),
            ['ip_source' => 'x_forwarded_for', 'trusted_proxies' => ['10.0.0.0/8']],
        ));
    }

    #[Test]
    public function xForwardedForSkipsTrustedProxiesFromTheRight(): void
    {
        $resolver = new ClientIpResolver();

        self::assertSame('198.51.100.5', $resolver->resolve(
            $this->request('10.0.0.2', ['X-Forwarded-For' => '198.51.100.5, 10.0.0.3']),
            ['ip_source' => 'x_forwarded_for', 'trusted_proxies' => ['10.0.0.0/8']],
        ));
    }

    #[Test]
    public function xForwardedForIgnoresAnAddressPrependedByTheClient(): void
    {
        $resolver = new ClientIpResolver();

        // 6.6.6.6 est à gauche : il est ignoré au profit de la première
        // adresse non fiable rencontrée en partant de la droite.
        self::assertSame('198.51.100.5', $resolver->resolve(
            $this->request('10.0.0.2', ['X-Forwarded-For' => '6.6.6.6, 198.51.100.5, 10.0.0.3']),
            ['ip_source' => 'x_forwarded_for', 'trusted_proxies' => ['10.0.0.0/8']],
        ));
    }

    #[Test]
    public function exactProxyAndIpv6CidrAreSupported(): void
    {
        $resolver = new ClientIpResolver();

        self::assertSame('2001:db9::5', $resolver->resolve(
            $this->request('2001:db8::1', ['X-Forwarded-For' => '2001:db9::5']),
            ['ip_source' => 'x_forwarded_for', 'trusted_proxies' => ['2001:db8::/32']],
        ));

        self::assertSame('198.51.100.5', $resolver->resolve(
            $this->request('127.0.0.1', ['X-Forwarded-For' => '198.51.100.5']),
            ['ip_source' => 'x_forwarded_for', 'trusted_proxies' => ['127.0.0.1']],
        ));
    }

    #[Test]
    public function invalidRemoteAddressFallsBackToNull(): void
    {
        $resolver = new ClientIpResolver();

        self::assertNull($resolver->resolve(
            $this->request('', []),
            ['ip_source' => 'remote', 'trusted_proxies' => []],
        ));
    }

    /** @param array<string, string> $headers */
    private function request(string $remote, array $headers): Request
    {
        return new Request(
            uri: '/',
            headers: $headers,
            server: ['REMOTE_ADDR' => $remote],
        );
    }
}
