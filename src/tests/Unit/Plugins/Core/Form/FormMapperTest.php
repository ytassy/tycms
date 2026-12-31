<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\Mapper\V1\FormResponseMapper;
use YTassy\Tycms\CoreExts\Form\Mapper\V1\FormVersionMapper;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\CoreExts\Form\Models\FormResponse;
use YTassy\Tycms\CoreExts\Form\Models\FormVersion;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class FormMapperTest extends FrameworkTestCase
{
    #[Test]
    public function aFormVersionIsMappedToItsVersionedView(): void
    {
        $app = $this->createApplication();
        $definition = new FormDefinition($app);
        $definition->id = 12;
        $definition->space_id = 3;
        $definition->admin_title = 'Contact';
        $definition->status = 'active';
        $version = new FormVersion($app);
        $version->id = 45;
        $version->version_number = 2;
        $version->status = 'published';
        $version->schema_version = 1;

        $view = FormVersionMapper::toView($definition, $version, ['pages' => []]);

        self::assertSame(12, $view->form_id);
        self::assertSame(3, $view->space_id);
        self::assertSame(45, $view->version_id);
        self::assertSame(2, $view->version_number);
        self::assertSame('Contact', $view->admin_title);
        self::assertSame('active', $view->definition_status);
        self::assertSame('published', $view->version_status);
        self::assertSame(['pages' => []], $view->content);
        self::assertSame(1, $view->schema_version);
    }

    #[Test]
    public function aFormResponseIsMappedWithoutItsSensitiveValues(): void
    {
        $app = $this->createApplication();
        $created = new DateTimeImmutable('2026-12-31 10:00:00');
        $submitted = new DateTimeImmutable('2026-12-31 10:05:00');
        $response = new FormResponse($app);
        $response->id = 90;
        $response->space_id = 4;
        $response->form_id = 12;
        $response->version_id = 45;
        $response->respondent_user_id = 8;
        $response->status = 'submitted';
        $response->answers = '{"q":"secret"}';
        $response->submission_token_hash = 'hash';
        $response->submitted_at = $submitted;
        $response->created = $created;
        $response->updated = $created;
        $response->created_by = 8;
        $response->updated_by = 9;

        $view = FormResponseMapper::toView($response);

        self::assertSame(90, $view->id);
        self::assertSame(4, $view->space_id);
        self::assertSame(12, $view->form_id);
        self::assertSame(45, $view->version_id);
        self::assertSame(8, $view->respondent_user_id);
        self::assertSame('submitted', $view->status);
        self::assertSame($submitted, $view->submitted_at);
        self::assertSame($created, $view->created);
        self::assertSame($created, $view->updated);
        self::assertSame(8, $view->created_by);
        self::assertSame(9, $view->updated_by);
        self::assertFalse(property_exists($view, 'answers'));
        self::assertFalse(property_exists($view, 'submission_token_hash'));
    }
}
