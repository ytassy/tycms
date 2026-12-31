<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormCaptchaContext;

final class FormCaptchaContextTest extends TestCase
{
    #[Test]
    public function itDetectsACaptchaElementInAnySection(): void
    {
        $content = [
            'pages' => [[
                'sections' => [[
                    'elements' => [
                        ['type' => 'form.question.text'],
                        ['type' => 'form.technical.captcha'],
                    ],
                ]],
            ]],
        ];

        self::assertTrue(FormCaptchaContext::declaresCaptcha($content));
        self::assertFalse(FormCaptchaContext::declaresCaptcha(['pages' => []]));
    }

    #[Test]
    public function itBuildsTheSameContextOnlyFromTrustedClaims(): void
    {
        $claims = [
            'form_id' => 12,
            'version_id' => 34,
            'owner_extension' => 'plg_form',
            'owner_type' => 'page-component',
            'owner_id' => 'page:7;node:9',
            'session_fingerprint' => 'secret',
        ];

        self::assertSame([
            'form_id' => 12,
            'version_id' => 34,
            'owner_extension' => 'plg_form',
            'owner_type' => 'page-component',
            'owner_id' => 'page:7;node:9',
        ], FormCaptchaContext::fromClaims($claims));
    }

    #[Test]
    public function itIgnoresInvalidClaimsAndMustNotExposeACaptchaWithoutElement(): void
    {
        self::assertSame([], FormCaptchaContext::fromClaims([
            'form_id' => '12',
            'version_id' => 0,
            'owner_extension' => '',
            'owner_type' => ['page-component'],
        ]));

        self::assertNull(FormCaptchaContext::publicPayload(['pages' => []], ['form_id' => 1]));
    }

    #[Test]
    public function itPublishesThePurposeAndContextForACaptchaForm(): void
    {
        $content = [
            'pages' => [[
                'sections' => [[
                    'elements' => [['type' => 'form.technical.captcha']],
                ]],
            ]],
        ];

        self::assertSame([
            'purpose' => 'form-submission',
            'context' => ['form_id' => 12, 'version_id' => 34],
        ], FormCaptchaContext::publicPayload($content, ['form_id' => 12, 'version_id' => 34]));
    }
}
