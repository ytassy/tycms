<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Tracking;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Tracking\Configuration;

final class ConfigurationTest extends TestCase
{
    #[Test]
    public function defaultsAndFormDefaultsNormalizeToTheSameContract(): void
    {
        $defaults = Configuration::defaults();
        $normalized = Configuration::normalize(Configuration::formDefaults());

        self::assertSame($defaults['enabled'], $normalized['enabled']);
        self::assertSame($defaults['retention_days'], $normalized['retention_days']);
        self::assertSame($defaults['score_base'], $normalized['score_base']);
        self::assertSame($defaults['score_source_points'], $normalized['score_source_points']);
        self::assertEquals($defaults['score_country_points'], $normalized['score_country_points']);
        self::assertSame($defaults['score_no_referrer_exempt'], $normalized['score_no_referrer_exempt']);
        self::assertSame($defaults['score_rules'], $normalized['score_rules']);
        self::assertSame($defaults['ignore_paths'], $normalized['ignore_paths']);
        self::assertSame($defaults['ip_source'], $normalized['ip_source']);
        self::assertSame($defaults['trusted_proxies'], $normalized['trusted_proxies']);
        self::assertSame($defaults['js_events_enabled'], $normalized['js_events_enabled']);
        self::assertSame($defaults['scroll_thresholds'], $normalized['scroll_thresholds']);
        self::assertSame($defaults['respect_dnt'], $normalized['respect_dnt']);
        self::assertSame($defaults['respect_gpc'], $normalized['respect_gpc']);
    }

    #[Test]
    public function editorOutputNeverContainsTheStoredLicenseKey(): void
    {
        $editor = Configuration::toEditor([
            'maxmind_license_key' => 'tycmscrypt:v1:secret',
        ]);

        self::assertArrayNotHasKey('maxmind_license_key', $editor);
    }

    #[Test]
    public function rulesJsonIsValidatedAndNormalized(): void
    {
        $rules = Configuration::normalize([
            'score_rules' => json_encode([
                [
                    'if' => [
                        'country_code' => ['in' => ['be']],
                        'page_count' => ['lte' => 1],
                        'duration_sec' => ['lt' => 15],
                    ],
                    'points' => -15,
                    'label' => 'Belgique, rebond court',
                ],
            ], JSON_THROW_ON_ERROR),
        ])['score_rules'];

        self::assertCount(1, $rules);
        self::assertSame('BE', $rules[0]['if']['country_code']['in'][0]);
        self::assertSame(-15, $rules[0]['points']);
        self::assertSame('Belgique, rebond court', $rules[0]['label']);
    }


    #[Test]
    public function jsonObjectsFromTheOrmAreAccepted(): void
    {
        $result = Configuration::normalize([
            'score_source_points' => (object) ['organic' => 10],
            'score_country_points' => (object) ['FR' => 15],
            'score_rules' => [
                (object) [
                    'if' => (object) [
                        'country_code' => (object) ['in' => ['BE']],
                    ],
                    'points' => -15,
                    'label' => 'BE',
                ],
            ],
        ]);

        self::assertSame(10, $result['score_source_points']['organic']);
        self::assertSame(15, $result['score_country_points']['FR']);
        self::assertSame('BE', $result['score_rules'][0]['if']['country_code']['in'][0]);

        $editor = Configuration::toEditor($result);
        self::assertStringContainsString('organic:10', $editor['score_source_points']);
        self::assertStringContainsString('FR:15', $editor['score_country_points']);
        self::assertStringContainsString('"if"', $editor['score_rules']);
    }

    #[Test]
    public function unknownRuleFieldIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize([
            'score_rules' => json_encode([
                ['if' => ['unknown_field' => ['eq' => 1]], 'points' => -5],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    #[Test]
    public function unknownRuleOperatorIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize([
            'score_rules' => json_encode([
                ['if' => ['page_count' => ['contains' => 1]], 'points' => -5],
            ], JSON_THROW_ON_ERROR),
        ]);
    }




    #[Test]
    public function scrollThresholdsAreDeduplicatedAndSorted(): void
    {
        self::assertSame(
            [25, 50, 100],
            Configuration::normalize(['scroll_thresholds' => '100,25,50,25'])['scroll_thresholds'],
        );
    }

    #[Test]
    public function invalidScrollThresholdIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize(['scroll_thresholds' => '0,50,101']);
    }

    #[Test]
    public function trustedProxiesAcceptAddressesAndCidrs(): void
    {
        $result = Configuration::normalize([
            'trusted_proxies' => "10.0.0.0/8\n2001:db8::/32\n127.0.0.1",
        ])['trusted_proxies'];

        self::assertSame(['10.0.0.0/8', '2001:db8::/32', '127.0.0.1'], $result);
    }

    #[Test]
    public function trustedProxyPrefixOutOfRangeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize(['trusted_proxies' => '10.0.0.0/33']);
    }

    #[Test]
    public function trustAllPrefixIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize(['trusted_proxies' => '0.0.0.0/0']);
    }

    #[Test]
    public function invalidIpSourceIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize(['ip_source' => 'auto']);
    }

    #[Test]
    public function numericOperatorOnAStringFieldIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize([
            'score_rules' => json_encode([
                ['if' => ['country_code' => ['gt' => 'FR']], 'points' => -5],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    #[Test]
    public function invalidCountryCodeInPointsIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize([
            'score_country_points' => "FRA:15\n",
        ]);
    }

    #[Test]
    public function invalidIgnoredPathIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize([
            'ignore_paths' => "administrator\n",
        ]);
    }

    #[Test]
    public function pointsOutsideRangeAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Configuration::normalize([
            'score_source_points' => "organic:200\n",
        ]);
    }
}
