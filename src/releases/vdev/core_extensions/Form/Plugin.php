<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form;

use Override;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageComponentCatalog;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\IPageComponentProvider;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTriggers;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationProvider;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationLanguageActions;
use YTassy\Tycms\CoreExts\Automation\Language\Action\IAutomationLanguageProvider;
use YTassy\Tycms\CoreExts\Automation\Language\LanguageVersion;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinitionRegistry;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventRegistry;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\IEventProvider;
use YTassy\Tycms\CoreExts\Form\Automation\FormAutomationDefinitions;
use YTassy\Tycms\CoreExts\Form\Event\FormEventDefinitions;
use YTassy\Tycms\CoreExts\Form\Controller\FormAdminController;
use YTassy\Tycms\CoreExts\Form\Controller\FormResponseAdminController;
use YTassy\Tycms\CoreExts\Form\Controller\FormSubmissionController;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentDefaults;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentProjector;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentValidator;
use YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1\FormExtensionServices;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\IFormQuestionTypeProvider;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormPublicRuntime;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormResponseService;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeEngine;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormVersions;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Services\FormServices;
use YTassy\Tycms\CoreExts\Form\Migration\Mig_1_0_0;
use YTassy\Tycms\CoreExts\Form\Migration\Mig_1_0_1;
use YTassy\Tycms\CoreExts\Form\Migration\Mig_1_0_2;
use YTassy\Tycms\CoreExts\Form\PageComponents\UserForm;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionCatalog;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1\FormPublicRuntime as FormPublicRuntimeImplementation;
use YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1\FormResponseService as FormResponseServiceImplementation;
use YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1\FormRuntimeEngine as FormRuntimeEngineImplementation;
use YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1\FormVersionReader;
use YTassy\Tycms\Extensions\BasePlugin;
use YTassy\Tycms\Extensions\ExtensionRuntimeContext;

/**
 * Extension Core des formulaires destinés aux visiteurs et aux utilisateurs.
 *
 * Elle est indépendante du moteur de formulaires techniques `Lib\Forms\Form` :
 * seules les identités, les états, les relations et les ACL vivent en SQL, le
 * reste du formulaire étant un contenu JSON versionné.
 */
final class Plugin extends BasePlugin implements IPageComponentProvider, IEventProvider, IAutomationProvider, IAutomationLanguageProvider
{
    public function getUnavailabilityReason(ExtensionRuntimeContext $context): ?string
    {
        return null;
    }

    private ?FormQuestionTypeRegistry $questionTypeRegistry = null;
    private ?FormVersionContentValidator $contentValidator = null;
    private ?FormVersionContentProjector $contentProjector = null;
    private ?FormVersionContentDefaults $contentDefaults = null;
    private ?FormRuntimeEngine $runtimeEngine = null;
    private ?FormPublicRuntime $publicRuntime = null;
    private ?FormVersions $versionReader = null;

    public function __construct(Application|BaseApplicationItem $app)
    {
        parent::__construct($app);

        $this->app->bindExtensionService(FormServices::class, FormExtensionServices::class);
    }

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
            '1.0.1' => [Mig_1_0_1::class],
            '1.0.2' => [Mig_1_0_2::class],
        ];
    }

    public function coreOnRegisterLanguageActions(int $languageVersion, AutomationLanguageActions $actions): void
    {
        if ($languageVersion !== LanguageVersion::V2) {
            return;
        }

        foreach (FormAutomationDefinitions::actions() as $definition) {
            $actions->register($definition);
        }
    }

    public function coreOnRegisterAutomationTriggers(AutomationTriggers $triggers): void
    {
        $triggers->register(FormAutomationDefinitions::trigger());
        $triggers->register(FormAutomationDefinitions::displayTrigger());
    }

    public function coreOnRegisterEventTypes(EventRegistry $registry): void
    {
        foreach (FormEventDefinitions::all(
            fn (int $formId, ?string $view): ?string => $this->administratorFormPath($formId, $view),
        ) as $definition) {
            $registry->register($definition);
        }
    }

    /**
     * Chemin interne d'un formulaire, ou null sans routeur.
     *
     * Un run d'automatisation initialise l'application sans routes : le lien
     * reste facultatif et ne doit pas faire échouer le métier.
     */
    private function administratorFormPath(int $formId, ?string $view): ?string
    {
        if (!array_key_exists('AdministratorHome', $this->router->getAllRoutes())) {
            return null;
        }

        $suffix = $view === null
            ? '#/forms'
            : '#/forms/' . $formId . '/' . $view;

        return $this->url('AdministratorHome') . $suffix;
    }

    public function coreOnRegisterAclPermissions(): BasePermissions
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

    public function getControllers(): array
    {
        return [
            new FormAdminController($this),
            new FormResponseAdminController($this),
            new FormSubmissionController($this),
        ];
    }

    /**
     * Déclare le composant de page public auprès du registre Core.
     *
     * Le registre associe le propriétaire réel et refuse les identifiants
     * invalides ou répétés, comme pour tout composant de page.
     */
    public function coreOnRegisterPageComponents(PageComponentCatalog $registry): void
    {
        $registry->withOwner('plg_form', static function () use ($registry): void {
            $registry->register(UserForm::class);
        });
    }

    /**
     * Services de contenu construits avec le registre déjà collecté.
     *
     * Ils restent internes à `plg_form` ; une extension hôte passe par les
     * services publics de `ExtensionApi` et par son propre WF.
     */
    public function getContentValidator(): FormVersionContentValidator
    {
        return $this->contentValidator ??= new FormVersionContentValidator($this->requireQuestionTypeRegistry());
    }

    public function getContentProjector(): FormVersionContentProjector
    {
        return $this->contentProjector ??= new FormVersionContentProjector($this->requireQuestionTypeRegistry());
    }

    public function getContentDefaults(): FormVersionContentDefaults
    {
        return $this->contentDefaults ??= new FormVersionContentDefaults($this->requireQuestionTypeRegistry());
    }

    public function getRuntimeEngine(): FormRuntimeEngine
    {
        return $this->runtimeEngine ??= new FormRuntimeEngineImplementation($this->requireQuestionTypeRegistry());
    }

    public function getPublicRuntime(): FormPublicRuntime
    {
        return $this->publicRuntime ??= new FormPublicRuntimeImplementation($this);
    }

    public function getResponseService(): FormResponseService
    {
        $this->requireQuestionTypeRegistry();

        return $this->app->getOrAddSharedExtensionsClass(FormResponseServiceImplementation::class);
    }

    public function getVersionReader(): FormVersions
    {
        return $this->versionReader ??= $this->app->getOrAddSharedExtensionsClass(FormVersionReader::class);
    }

    private function requireQuestionTypeRegistry(): FormQuestionTypeRegistry
    {
        if ($this->questionTypeRegistry === null) {
            throw new \LogicException('Le registre des types de question n’est pas initialisé.');
        }

        return $this->questionTypeRegistry;
    }
}
