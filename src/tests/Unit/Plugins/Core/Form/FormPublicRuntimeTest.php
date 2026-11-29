<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class FormPublicRuntimeTest extends FrameworkTestCase
{
    #[Test]
    public function projectionAndInitialAnswersArePrepared(): void
    {
        $plugin = $this->plugin();
        $content = $plugin->getContentDefaults()->createContent();
        $question = &$content['pages'][0]['sections'][0]['elements'][0];
        $question['label'] = ['fr' => 'Votre nom', 'en' => 'Your name'];
        $question['default'] = 'Jean';
        $questionId = $question['id'];
        unset($question);

        $prepared = $plugin->getPublicRuntime()->prepare($content, 'en', 1);

        self::assertSame('Your name', $prepared['content']['pages'][0]['sections'][0]['elements'][0]['label']);
        self::assertSame('Jean', $prepared['initial_answers'][$questionId]);
        self::assertArrayNotHasKey(
            $content['pages'][0]['sections'][0]['elements'][1]['id'],
            $prepared['initial_answers'],
        );
    }

    #[Test]
    public function existingAnswersReplaceDefaultsWithoutAddingKeys(): void
    {
        $plugin = $this->plugin();
        $content = $plugin->getContentDefaults()->createContent();
        $questionId = $content['pages'][0]['sections'][0]['elements'][0]['id'];

        $prepared = $plugin->getPublicRuntime()->prepare(
            $content,
            'fr',
            1,
            [$questionId => 'Marie', 'question-inconnue' => 'x'],
        );

        self::assertSame('Marie', $prepared['initial_answers'][$questionId]);
        self::assertArrayNotHasKey('question-inconnue', $prepared['initial_answers']);
    }

    #[Test]
    public function conditionsAndDynamicOptionsMakeTheVersionUnavailable(): void
    {
        $plugin = $this->plugin();
        $content = $plugin->getContentDefaults()->createContent();

        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => $content['pages'][0]['sections'][0]['elements'][0]['id'], 'operator' => 'is_empty'],
            'then' => [],
        ]];

        try {
            $plugin->getPublicRuntime()->prepare($content, 'fr', 1);
            self::fail('Une version conditionnelle a été rendue.');
        } catch (FormRuntimeException $exception) {
            self::assertSame('conditions_unavailable', $exception->errorCode);
        }

        $content = $plugin->getContentDefaults()->createContent();
        $content['pages'][0]['sections'][0]['elements'][0]['type'] = 'form.question.select';
        $content['pages'][0]['sections'][0]['elements'][0]['config'] = [
            'options_source' => ['mode' => 'automation', 'scenario_key' => 'workshop-events'],
        ];

        try {
            $plugin->getPublicRuntime()->prepare($content, 'fr', 1);
            self::fail('Une version à options dynamiques a été rendue.');
        } catch (FormRuntimeException $exception) {
            self::assertSame('dynamic_options_unavailable', $exception->errorCode);
        }
    }

    private function plugin(): Plugin
    {
        $plugin = new Plugin($this->createApplication());
        $plugin->onAfterLoadExtensions();

        return $plugin;
    }
}
