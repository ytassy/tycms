<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Form\Conditions\FormRuleActionExecutor;

final class FormRuleActionExecutorTest extends TestCase
{
    #[Test]
    public function firstVisibilityAndValueActionsWinInRuleOrder(): void
    {
        $content = $this->content([
            $this->rule([
                ['action' => 'hide', 'target' => 'section-a'],
                ['action' => 'set_value', 'target' => 'q-a', 'value' => 'premier'],
            ]),
            $this->rule([
                ['action' => 'show', 'target' => 'section-a'],
                ['action' => 'set_value', 'target' => 'q-a', 'value' => 'second'],
            ], 'q-b', 'eq', 'non'),
        ]);

        $result = (new FormRuleActionExecutor())->execute($content, $this->answers());

        self::assertFalse($result->isVisible('section-a'));
        self::assertFalse($result->isVisible('q-a'));
        self::assertSame('premier', $result->controlledValue('q-a'));

        // Une règle dont la condition est fausse ne s'applique pas.
        self::assertTrue($result->isVisible('section-b'));
        self::assertNull($result->controlledValue('q-b'));
    }

    #[Test]
    public function aHiddenAncestorMasksChildrenEvenAfterShow(): void
    {
        $content = $this->content([
            $this->rule([
                ['action' => 'hide', 'target' => 'page-1'],
                ['action' => 'show', 'target' => 'q-a'],
            ]),
            $this->rule([
                ['action' => 'show', 'target' => 'q-a'],
            ], 'q-b', 'eq', 'non'),
        ]);

        $result = (new FormRuleActionExecutor())->execute($content, $this->answers());

        self::assertFalse($result->isVisible('page-1'));
        self::assertFalse($result->isVisible('section-a'));
        self::assertFalse($result->isVisible('q-a'));
    }

    #[Test]
    public function defaultVisibilityAndCopyValueUseInitialAnswers(): void
    {
        $content = $this->content([
            $this->rule([
                ['action' => 'copy_value', 'target' => 'q-a', 'source' => 'q-b'],
            ]),
        ]);

        $result = (new FormRuleActionExecutor())->execute($content, $this->answers());

        self::assertTrue($result->isVisible('q-a'));
        self::assertSame('b', $result->controlledValue('q-a'));
    }

    #[Test]
    public function disabledRulesAreIgnored(): void
    {
        $rule = $this->rule([['action' => 'hide', 'target' => 'q-a']]);
        $rule['enabled'] = false;

        $result = (new FormRuleActionExecutor())->execute($this->content([$rule]), $this->answers());

        self::assertTrue($result->isVisible('q-a'));
        self::assertFalse($result->isControlled('q-a'));
    }

    /** @param list<array<string, mixed>> $rules @return array<string, mixed> */
    private function content(array $rules): array
    {
        return [
            'pages' => [[
                'id' => 'page-1',
                'kind' => 'page',
                'sections' => [[
                    'id' => 'section-a',
                    'kind' => 'section',
                    'elements' => [
                        ['id' => 'q-a', 'kind' => 'question', 'type' => 'form.question.text'],
                    ],
                ], [
                    'id' => 'section-b',
                    'kind' => 'section',
                    'elements' => [
                        ['id' => 'q-b', 'kind' => 'question', 'type' => 'form.question.text'],
                    ],
                ]],
            ]],
            'rules' => $rules,
        ];
    }

    /** @param list<array<string, mixed>> $then @return array<string, mixed> */
    private function rule(array $then, string $question = 'q-a', string $operator = 'is_not_empty'): array
    {
        return [
            'id' => '11111111-1111-4111-8111-' . substr(bin2hex(random_bytes(6)), 0, 12),
            'enabled' => true,
            'when' => ['question' => $question, 'operator' => $operator],
            'then' => $then,
        ];
    }

    /** @return array<string, mixed> */
    private function answers(): array
    {
        return ['q-a' => 'a', 'q-b' => 'b'];
    }
}
