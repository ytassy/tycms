<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeDefinition;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypes;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionCatalog;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\CoreExts\Form\Question\Native\TextQuestionType;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class FormQuestionTypeRegistryTest extends FrameworkTestCase
{
    #[Test]
    public function nativeCatalogueIsRegisteredUnderItsRealOwner(): void
    {
        $registry = $this->registry();

        self::assertCount(25, $registry->definitions());
        self::assertTrue($registry->has('form.question.text'));
        self::assertTrue($registry->has('form.technical.submit'));
        self::assertTrue($registry->has('form.technical.captcha'));
        self::assertTrue($registry->has('form.question.datetime'));
        self::assertTrue($registry->has('form.question.slider'));
        self::assertSame('plg_form', $registry->ownerOf('form.question.text'));
        self::assertSame('plg_form', $registry->ownerOf('form.technical.submit'));
        self::assertSame('fa-solid fa-font', $registry->find('form.question.text')?->icon);
        self::assertNull($registry->find('form.question.password'));
    }

    #[Test]
    public function aTypeCannotBeRegisteredOutsideAProvider(): void
    {
        $registry = new FormQuestionTypeRegistry($this->createApplication());

        $this->expectException(\YTassy\Tycms\Exceptions\TechException::class);
        $registry->register($this->definition('form.question.text', TextQuestionType::class));
    }

    #[Test]
    public function duplicateAndInvalidIdentifiersAreRefused(): void
    {
        $registry = $this->registry();

        foreach (['form.question.text', 'invalid', 'Form.Question.Text', 'form..text'] as $index => $identifier) {
            try {
                $registry->registerProvider('plg_form', new class($identifier) implements \YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\IFormQuestionTypeProvider {
                    public function __construct(private readonly string $identifier) {}

                    public function formOnRegisterQuestionTypes(FormQuestionTypes $registry): void
                    {
                        $registry->register(new FormQuestionTypeDefinition(
                            id: $this->identifier,
                            label: 'Test',
                            category: 'Test',
                            handlerClass: TextQuestionType::class,
                        ));
                    }
                });
                self::fail('Identifiant accepté : ' . $identifier);
            } catch (\YTassy\Tycms\Exceptions\TechException) {
                self::assertTrue(true, 'refus ' . $index);
            }
        }
    }

    #[Test]
    public function handlerMustBeConcreteAndImplementTheContract(): void
    {
        $registry = new FormQuestionTypeRegistry($this->createApplication());

        $this->expectException(\YTassy\Tycms\Exceptions\TechException::class);
        $registry->registerProvider('plg_form', new class implements \YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\IFormQuestionTypeProvider {
            public function formOnRegisterQuestionTypes(FormQuestionTypes $registry): void
            {
                $registry->register(new FormQuestionTypeDefinition(
                    id: 'form.question.absent',
                    label: 'Absent',
                    category: 'Test',
                    handlerClass: 'YTassy\\Tycms\\AbsentHandler',
                ));
            }
        });
    }

    #[Test]
    public function handlerIsInstantiatedOnceAndDecoratedWithTheRegistry(): void
    {
        $registry = $this->registry();
        $first = $registry->handler('form.question.text');

        self::assertInstanceOf(TextQuestionType::class, $first);
        self::assertSame($first, $registry->handler('form.question.text'));
        self::assertNull($registry->handler('form.question.unknown'));
    }

    #[Test]
    public function contextRejectsAnEmptyLocale(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new FormQuestionContext(['id' => 'q'], [], \YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode::CREATE, '');
    }

    #[Test]
    public function rendererModeOnlyAcceptsKnownValues(): void
    {
        self::assertNull(\YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode::tryFrom('write'));
        self::assertSame(
            \YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode::PREVIEW,
            \YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode::tryFrom('preview'),
        );
    }

    private function registry(): FormQuestionTypeRegistry
    {
        $registry = new FormQuestionTypeRegistry($this->createApplication());
        $registry->registerProvider('plg_form', new FormQuestionCatalog());

        return $registry;
    }

    private function definition(string $id, string $handler): FormQuestionTypeDefinition
    {
        return new FormQuestionTypeDefinition(
            id: $id,
            label: 'Test',
            category: 'Test',
            handlerClass: $handler,
        );
    }
}
