<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\IExtensionEvents;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageComponentCatalog;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\IPageComponentProvider;
use YTassy\Tycms\Extensions\BasePlugin;
use YTassy\Tycms\Extensions\ExtensionRuntimeContext;
use YTassy\Tycms\Lib\Forms\Form;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsAdminApiController;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsLessonApiController;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsOrdersApiController;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsPublicController;
use YTassy\Tycms\Plugins\Lms\Migration\Mig_1_0_0;
use YTassy\Tycms\Plugins\Lms\Migration\Mig_1_0_1;
use YTassy\Tycms\Plugins\Lms\Migration\Mig_1_0_2;
use YTassy\Tycms\Plugins\Lms\Migration\Mig_1_0_3;
use YTassy\Tycms\Plugins\Lms\Migration\Mig_1_0_4;
use YTassy\Tycms\Plugins\Lms\Migration\Mig_1_0_5;
use YTassy\Tycms\Plugins\Lms\Migration\Mig_1_0_6;
use YTassy\Tycms\Plugins\Lms\PageComponents\CourseList;
use YTassy\Tycms\Plugins\Lms\PageComponents\LmsLink;

/**
 * Extension LMS.
 *
 * L'extension fournit le socle de données, les permissions et les pages
 * d'administration. L'accès se fait par la section LMS de la barre latérale ;
 * aucun type de menu public ni écran autonome n'est déclaré.
 */
final class Plugin extends BasePlugin implements IPageComponentProvider, IExtensionEvents
{
    public function getName(): string { return 'LMS'; }

    public function getUnavailabilityReason(ExtensionRuntimeContext $context): ?string
    {
        return null;
    }

    public function getDescription(): string { return 'Plateforme de formation : cours, leçons et progression.'; }

    #[Override]
    public function getIconClass(): string { return 'fa-solid fa-graduation-cap'; }

    public function getFrontendEntry(): string { return 'src/main.js'; }

    public function coreOnRegisterPageComponents(PageComponentCatalog $registry): void
    {
        $registry->register(CourseList::class);
        $registry->register(LmsLink::class);
    }

    public function getControllers(): array
    {
        return [
            new LmsAdminApiController($this),
            new LmsPublicController($this),
            new LmsLessonApiController($this),
            new LmsOrdersApiController($this),
        ];
    }

    #[Override]
    public function coreOnRegisterAclPermissions(): BasePermissions
    {
        return new Permissions($this);
    }

    /**
     * L'écran LMS est accessible depuis la section de barre latérale admin.
     * Aucun type de menu public n'est déclaré pour cette extension.
     */
    #[Override]
    public function coreOnRegisterMenuTypes(): array
    {
        return [];
    }

    #[Override]
    public function coreRegisterConfigForm(): Form
    {
        return new Form($this, [
            'id' => 'lms.config',
            'version' => 3,
            'sections' => [[
                'id' => 'settings',
                'label' => 'Réglages LMS',
                'fields' => [
                    [
                        'type' => 'core.note',
                        'description' => 'Modèles par défaut du portail d’acceptation des prérequis. Ils sont hérités par les catégories qui ne définissent pas leur propre message.',
                    ],
                    [
                        'name' => 'acceptance_message',
                        'type' => 'core.rich_text',
                        'label' => 'Message d’acceptation des prérequis',
                        'default' => '',
                        'description' => 'Utilisez %user_name%, %user_email%, %user_id% et %acceptance_lessons%.',
                        'validation' => ['maxLength' => 50000],
                    ],
                    [
                        'name' => 'acceptance_lesson_template',
                        'type' => 'core.rich_text',
                        'label' => 'Texte de chaque leçon à accepter',
                        'default' => '',
                        'description' => 'Utilisez %title%, %url% et %course_title%.',
                        'validation' => ['maxLength' => 20000],
                    ],
                ],
            ]],
        ]);
    }

    /** La vue est compilée et enregistrée par le bundle Vue de l’extension. */
    #[Override]
    public function getConfigViewComponentName(): string
    {
        return 'lms/config';
    }

    #[Override]
    public function coreLanguageCatalogFiles(): array
    {
        return [];
    }

    #[Override]
    protected function _getMigrations(): array
    {
        return [
            '1.0.0' => [Mig_1_0_0::class],
            '1.0.1' => [Mig_1_0_1::class],
            '1.0.2' => [Mig_1_0_2::class],
            '1.0.3' => [Mig_1_0_3::class],
            '1.0.4' => [Mig_1_0_4::class],
            '1.0.5' => [Mig_1_0_5::class],
            '1.0.6' => [Mig_1_0_6::class],
        ];
    }

    /** Retirer les tables et droits du LMS lors d'une désinstallation explicite. */
    #[Override]
    public function uninstallExtension(): void
    {
        $this->db->executeMultiple(<<<SQL
            DROP TABLE IF EXISTS `lms_orders`;
            DROP TABLE IF EXISTS `lms_lesson_acceptances`;
            DROP TABLE IF EXISTS `lms_lesson_progress`;
            DROP TABLE IF EXISTS `lms_lessons`;
            DROP TABLE IF EXISTS `lms_topics`;
            DROP TABLE IF EXISTS `lms_course_publications`;
            DROP TABLE IF EXISTS `lms_courses`;
            DROP TABLE IF EXISTS `lms_categories`;
        SQL);

        $this->db->execute('DELETE FROM acl_permissions WHERE extension = %', ['plg_lms']);
        $this->db->execute('DELETE FROM config WHERE extension = %', ['plg_lms']);
    }
}
