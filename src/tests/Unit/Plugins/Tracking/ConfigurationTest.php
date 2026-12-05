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
