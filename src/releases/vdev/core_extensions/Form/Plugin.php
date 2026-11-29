<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\IFormQuestionTypeProvider;
use YTassy\Tycms\CoreExts\Form\Migration\Mig_1_0_0;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionCatalog;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\Extensions\BasePlugin;

/**
 * Extension Core des formulaires destinés aux visiteurs et aux utilisateurs.
 *
 * Elle est indépendante du moteur de formulaires techniques `Lib\Forms\Form` :
 * seules les identités, les états, les relations et les ACL vivent en SQL, le
 * reste du formulaire étant un contenu JSON versionné.
 */
final class Plugin extends BasePlugin
{
    private ?FormQuestionTypeRegistry $questionTypeRegistry = null;

    public function getName(): string
    {
        return 'Formulaires';
    }

    public function getVersion(): string
    {
        // Les extensions Core partagent la version du système.
        return APP_VERSION;
    }

    public function getDescription(): string
    {
        return 'Formulaires utilisateur versionnés, réponses et évaluation.';
    }

    public function getIconClass(): string
    {
        return 'fa-solid fa-clipboard-question';
    }

    #[Override]
    protected function _getMigrations(): array
    {
        return [
            '1.0.0' => [Mig_1_0_0::class],
        ];
    }

    public function coreOnRegisterAclPermissions(): ?BasePermissions
    {
        return new Permissions($this);
    }

    /**
     * Collecte le catalogue natif puis les types des extensions chargées.
     *
     * Les registres doivent être complets avant l'enregistrement des routes ;
     * aucun type n'est exécuté et aucune requête métier n'est lancée ici.
     */
    public function onAfterLoadExtensions(): void
    {
        $this->questionTypeRegistry = new FormQuestionTypeRegistry($this);
        $this->questionTypeRegistry->registerProvider('plg_form', new FormQuestionCatalog());

        foreach ($this->app->getExtensions() as $ownerId => $extension) {
            if ($extension === $this || !$extension instanceof IFormQuestionTypeProvider) {
                continue;
            }

            $this->questionTypeRegistry->registerProvider((string) $ownerId, $extension);
        }
    }

    public function getQuestionTypeRegistry(): ?FormQuestionTypeRegistry
    {
        return $this->questionTypeRegistry;
    }
}
