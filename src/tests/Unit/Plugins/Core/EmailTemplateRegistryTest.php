<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Mail\EmailTemplateDefinition;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\EmailTemplateRegistry;
use YTassy\Tycms\CoreExts\Core\Plugin;
use YTassy\Tycms\Exceptions\TechException;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class EmailTemplateRegistryTest extends FrameworkTestCase
{
    public function testCoreDefinitionsRegisterWithTheirOwner(): void
    {
        $app = $this->createApplication();
        $registry = new EmailTemplateRegistry($app);
        $plugin = new Plugin($app);

        foreach ($plugin->emailTemplates() as $definition) {
            $registry->register('plg_core', $definition);
        }

        self::assertCount(9, $registry->all());
        self::assertTrue($registry->get('plg_core__password_reset')['definition']->customizable);
        self::assertSame('Notification', $registry->get('plg_core__notification')['definition']->label);
        self::assertSame('Bienvenue après inscription',
            $registry->get('plg_core__registration_welcome')['definition']->label);
        self::assertTrue($registry->get('plg_core__mfa_code')['definition']->rootOnly);
        self::assertTrue($registry->get('plg_core__email_verification')['definition']->rootOnly);
        self::assertTrue($registry->get('plg_core__email_change_confirm')['definition']->rootOnly);
        self::assertTrue($registry->get('plg_core__security_notice')['definition']->rootOnly);
        self::assertContains('initial_password', array_map(
            static fn ($variable): string => $variable->name,
            $registry->get('plg_core__admin_account_welcome')['definition']->variables,
        ));
    }

    public function testCustomOwnerIsReservedForDatabaseTemplates(): void
    {
        $app = $this->createApplication();
        $registry = new EmailTemplateRegistry($app);

        // La clé `custom__...` appartient aux modèles créés dans l'administration.
        $this->expectException(TechException::class);
        $registry->register('custom', new EmailTemplateDefinition(
            id: 'reserved', label: 'Réservé', description: '',
            variants: ['fr' => ['subject' => 'Sujet', 'bodyHtml' => '<p>Contenu</p>']],
        ));
    }
}
