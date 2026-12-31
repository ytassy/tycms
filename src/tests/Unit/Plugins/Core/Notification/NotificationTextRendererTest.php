<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventDefinition;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationTextRenderer;

/**
 * Rendu des textes de notification.
 *
 * Les valeurs viennent de la charge utile du journal : une variable absente ou
 * non scalaire ne doit jamais produire de structure PHP dans le texte.
 */
final class NotificationTextRendererTest extends TestCase
{
    #[Test]
    public function bodyDependsOnTheRecipient(): void
    {
        $definition = $this->definition();
        $data = [
            'user' => ['name' => 'Camille'],
            'role' => ['name' => 'Rédacteur'],
            'actor' => ['name' => 'Alex'],
        ];

        self::assertSame(
            'Vous avez attribué Rédacteur à Camille.',
            NotificationTextRenderer::body($definition, $data, true),
        );
        self::assertSame(
            'Alex a attribué Rédacteur à Camille.',
            NotificationTextRenderer::body($definition, $data, false),
        );
    }

    #[Test]
    public function missingVariableBecomesEmpty(): void
    {
        $definition = $this->definition();

        self::assertSame(
            'Vous avez attribué  à .',
            NotificationTextRenderer::body($definition, [], true),
        );
    }

    #[Test]
    public function nonScalarValueIsIgnored(): void
    {
        $definition = new EventDefinition(
            id: 'core.test.scalar',
            label: 'Test',
            description: 'Test',
            title: 'Titre',
            bodySelf: 'Valeur : {payload}.',
            bodyOthers: 'Valeur : {payload}.',
        );

        self::assertSame(
            'Valeur : .',
            NotificationTextRenderer::body($definition, ['payload' => ['secret' => 'x']], true),
        );
    }

    #[Test]
    public function titleStaysOnOneLine(): void
    {
        $definition = new EventDefinition(
            id: 'core.test.title',
            label: 'Test',
            description: 'Test',
            title: "  Rôle\nattribué\r\nsur\tdeux lignes  ",
        );

        self::assertSame('Rôle attribué sur deux lignes', NotificationTextRenderer::title($definition));
    }

    #[Test]
    public function titleAcceptsVariablesFromThePayload(): void
    {
        $definition = new EventDefinition(
            id: 'core.test.title_vars',
            label: 'Test',
            description: 'Test',
            title: 'Rôle {role.name} attribué',
        );

        self::assertSame(
            'Rôle Rédacteur attribué',
            NotificationTextRenderer::title($definition, ['role' => ['name' => 'Rédacteur']]),
        );
    }

    #[Test]
    public function bodyNormalisesLineEndingsWithoutEscaping(): void
    {
        $definition = new EventDefinition(
            id: 'core.test.body',
            label: 'Test',
            description: 'Test',
            title: 'Titre',
            bodySelf: "Première ligne\r\nDeuxième <b>ligne</b>",
            bodyOthers: 'Autre',
        );

        self::assertSame(
            "Première ligne\nDeuxième <b>ligne</b>",
            NotificationTextRenderer::body($definition, [], true),
        );
    }

    #[Test]
    public function bodyIsBounded(): void
    {
        $definition = new EventDefinition(
            id: 'core.test.bounded',
            label: 'Test',
            description: 'Test',
            title: 'Titre',
            bodySelf: str_repeat('B', NotificationTextRenderer::BODY_MAX_LENGTH + 10),
            bodyOthers: 'Autre',
        );

        self::assertSame(
            NotificationTextRenderer::BODY_MAX_LENGTH,
            mb_strlen(NotificationTextRenderer::body($definition, [], true)),
        );
    }

    private function definition(): EventDefinition
    {
        return new EventDefinition(
            id: 'core.test.notified',
            label: 'Rôle attribué',
            description: 'Un rôle est attribué à un compte.',
            title: 'Rôle attribué',
            bodySelf: 'Vous avez attribué {role.name} à {user.name}.',
            bodyOthers: '{actor.name} a attribué {role.name} à {user.name}.',
        );
    }
}
