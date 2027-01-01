<?php

namespace YTassy\Tycms;

use YTassy\Tycms\Logging\Logger;

use BadMethodCallException;
use Configuration;
use ReflectionMethod;
use YTassy\Tycms\CoreExts\Core\Plugin as PluginCore;
use YTassy\Tycms\CoreExts\MainTemplate\Template as TemplateMain;
use YTassy\Tycms\CoreExts\Security\Plugin as PluginSecurity;
use YTassy\Tycms\CoreExts\Tools\Plugin as PluginTools;
use YTassy\Tycms\CoreExts\Matrix\Plugin as PluginMatrix;
use YTassy\Tycms\CoreExts\TyCatalog\Plugin as PluginTyCatalog;
use YTassy\Tycms\CoreExts\Automation\Plugin as PluginAutomation;
use YTassy\Tycms\CoreExts\Form\Plugin as PluginForm;
use YTassy\Tycms\CoreExts\Tracking\Plugin as PluginTracking;
use YTassy\Tycms\CoreExts\DataViz\Plugin as PluginDataViz;
use YTassy\Tycms\CoreExts\Test\Plugin as PluginTest;

use YTassy\Tycms\DB\Database;
use YTassy\Tycms\DB\Migrations\Migration;
use YTassy\Tycms\ErrorPages\ErrorPages;
use YTassy\Tycms\Exceptions\TechException;
use YTassy\Tycms\Extensions\BaseExtension;
use YTassy\Tycms\Extensions\BaseTemplate;
use YTassy\Tycms\Extensions\ExtensionCompatibility;
use YTassy\Tycms\Extensions\ExtensionMetadata;
use YTassy\Tycms\Extensions\ExtensionRuntimeContext;
use YTassy\Tycms\Lib\ObjectValidator\ObjectValidator;
use YTassy\Tycms\Lib\Forms\FormFactory;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Request\WebRequest;
use YTassy\Tycms\Response\ApiMessageResponse;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Response\HtmlResponse;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Response\RespLevel;
use YTassy\Tycms\Routing\Controller\BaseController;
use YTassy\Tycms\Routing\Route;
use YTassy\Tycms\Routing\Router;
use YTassy\Tycms\Session\DatabaseSession;
use YTassy\Tycms\Session\PhpSession;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tools\StringTools;
use YTassy\Tycms\User\PendingMessageQueue;

class Application
{
    private array $extensions = [];

    /** @var array<string, array{identifier:string, metadata:?array<string,mixed>, reason:string, type:string, folder:string}> */
    private array $unavailableExtensions = [];

    /** @var array<string, array<string, mixed>> */
    private array $installedExtensionMetadata = [];

    /** Identifiants livrés avec la release, distincts des extensions installées. */
    private array $coreExtensionIds = [];
    private ?Request $request = null;
    private ?Router $router = null;
    private Database $database;
    private Configuration $conf;
    private ?Logger $logger = null;
    private Session $session;
    private PendingMessageQueue $pendingMessageQueue;
    private ?Route $route = null;
    private ObjectValidator $objectValidator;

    /**
     * @var array<class-string, BaseApplicationItem>
     */
    private array $sharedExtensionsClasses = [];

    /**
     * Liaisons des contrats publics de l’API d’extension vers leur implémentation.
     *
     * @var array<class-string, class-string<BaseApplicationItem>>
     */
    private array $extensionServiceBindings = [];
    
    public function __construct(Configuration $conf)
    {
        $this->extensions = [];
        $this->unavailableExtensions = [];
        $this->installedExtensionMetadata = [];
        $this->coreExtensionIds = [];
        $this->request = null;
        $this->router = null;
        $this->conf = $conf;
    }

    public function getRequest(): ?Request
    {
        return $this->request;
    }

    /** @return array<BaseExtension> */
    public function getExtensions(): array
    {
        return $this->extensions;
    }

    /**
     * Extensions installées écartées avant chargement : métadonnées invalides,
     * incompatibilité avec le Core ou refus déclaré par l’extension.
     *
     * @return array<string, array{identifier:string, metadata:?array<string,mixed>, reason:string, type:string, folder:string}>
     */
    public function getUnavailableExtensions(): array
    {
        return $this->unavailableExtensions;
    }

    /**
     * Métadonnées valides de toutes les extensions installées, chargées ou non.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getInstalledExtensionMetadata(): array
    {
        return $this->installedExtensionMetadata;
    }

    /**
     * Une extension Core est livrée avec la release ; elle n'est pas installée
     * depuis un paquet dans extensions/. L'origine vient du chargeur, jamais
     * d'une valeur fournie par le navigateur.
     */
    public function isCoreExtension(string $extensionName): bool
    {
        return isset($this->coreExtensionIds[$extensionName]);
    }

    /** Accessible avant toute connexion SQL, session ou extension. */
    public function getLogger(): Logger
    {
        return $this->logger ??= new Logger($this->conf, APP_ROOT);
    }

    /** Métadonnées déjà disponibles, sans initialiser de service pour les logs. */
    public function getLogContext(): array
    {
        $context = ['route' => $this->route?->name, 'method' => $this->request?->method->value];
        if (isset($this->session)) {
            $context['space_id'] = $this->session->getSpaceId();
            $context['user_id'] = $this->session->getUserId();
        }
        return $context;
    }

    public function getConf(): Configuration
    {
        return $this->conf;
    }

    public function getMediasRoot(): string
    {
        // Une ancienne configuration locale peut ne pas déclarer cette option.
        $confVars = get_object_vars($this->conf);
        $root = array_key_exists('medias_root', $confVars) ? $this->conf->medias_root : APP_ROOT . '/public/medias';
        if (trim($root) === '') {
            throw new TechException('The configured media root must be a non-empty path.');
        }

        return $root;
    }

    public function getDatabase() : Database{
        return $this->database;
    }

    public function getSession() : Session{
        return $this->session;
    }

    public function getRouter() : Router{
        return $this->router;
    }

    public function getRoute() : ?Route{
        return $this->route;
    }

    public function getPendingMessageQueue() : PendingMessageQueue{
        return $this->pendingMessageQueue;
    }

    public function getObjectValidator() : ObjectValidator{
        if (!isset($this->objectValidator)) {
            $this->objectValidator = new ObjectValidator($this);
        }

        return $this->objectValidator;
    }

    public function initialise(?Request $request = null)
    {
        try {
            $this->initialiseOrThrow($request);
        } catch(\Throwable $ex) {
            $this->getLogger()->capture($ex);
            ErrorPages::printErrorPageAndExit("Erreur dans l'application", "Une erreur innatendue est survenue. Contactez le Webmaster", 500, $this->conf, $ex);
        }
    }

    /**
     * Initialise l'application en propageant les erreurs ; l'Updater peut
     * omettre la session HTTP. Une session de run peut être injectée pour
     * isoler une exécution d'automation du contexte HTTP courant.
     */
    public function initialiseOrThrow(
        ?Request $request = null,
        bool $initializeSession = true,
        ?Session $session = null,
        bool $registerRoutes = true,
    ): void {
        $this->conf->assertInstallationSecret();

        $this->getLogger()->registerShutdown();

        // PendingMessageQueue
        $this->pendingMessageQueue = new PendingMessageQueue($this);

        // Database
        $this->database = new Database($this);

        // Object Validator
        $this->objectValidator = new ObjectValidator($this);

        // Request
        $this->request = $request ?? new WebRequest();

        // Une base neuve conserve l'installation automatique. Sur une base
        // existante, une action explicite déclenche les migrations restantes.
        $migration = null;
        if (!Migration::tableExists($this->database)) {
            $this->conf->assertFirstAdministratorSettings();
            $migration = new Migration($this);
            $migration->runCoreMigrations();
        }

        $this->loadConfiguredExtensions($migration);

        // Load Session AFTER. Une session de run injectée évite toute
        // dépendance à la session HTTP de la requête courante.
        if ($session !== null) {
            $this->session = $session;
        } elseif ($this->conf->session_handler == 'database') {
            $this->session = new DatabaseSession($this);
        } else {
            $this->session = new PhpSession($this);
        }

        if ($initializeSession) {
            $this->session->initialize();
        }

        // All extension Loaded
        $this->callExtensionEvent('onAfterLoadExtensions');

        // Form field types must be known before a controller can build a
        // form definition. This explicit event also includes components,
        // modules and templates, which are loaded after plug-ins.
        /** @var FormFactory $formFactory */
        $formFactory = $this->getOrAddSharedExtensionsClass(FormFactory::class);
        $this->callExtensionEvent('onRegisterFormTypes', [$formFactory]);

        // Les extensions déclarent ici leurs catalogues de capacités (composants,
        // menus, rôles…), une fois chargées et avant toute route. Ce point ne
        // dépend ni du routage ni du Space : un parcours sans routes, comme
        // l'exécution d'un scénario ou d'un programme MCP, en dispose donc
        // aussi. Le framework ne nomme aucun métier ; chaque extension décide
        // de ce qu'elle prépare.
        $this->callExtensionEvent('onPrepareExtensions');

        // Router. Un run d'automation n'a pas besoin de routes publiques et
        // évite ainsi les dépendances de langue, de menu et de WAF du Space.
        $this->router = new Router($this);

        if ($registerRoutes) {
            $this->router->cleanAndRegisterRoutes();
            $this->callExtensionEvent('onRegisterRoutes', [$this->router]);
        }

        $this->callExtensionEvent('onApplicationInitialised', [$this]);
    }

    /** Exécute les migrations de la release chargée, sans session ni routage. */
    public function runMigrationsOrThrow(): void
    {
        if ($this->conf->RESET_DATABASE) {
            throw new TechException('La remise à zéro de la base est interdite pendant une mise à jour.');
        }

        // Une nouvelle instance évite tout mélange avec une application déjà démarrée.
        if (isset($this->database) || $this->extensions !== []) {
            throw new TechException('Une nouvelle instance Application est requise pour les migrations.');
        }

        $this->conf->assertInstallationSecret();

        $this->pendingMessageQueue = new PendingMessageQueue($this);
        $this->request = new Request();
        $this->database = new Database($this);
        $this->objectValidator = new ObjectValidator($this);


        if (!Migration::tableExists($this->database)) {
            $this->conf->assertFirstAdministratorSettings();
        }

        $migration = new Migration($this);
        $migration->runCoreMigrations();

        $this->loadConfiguredExtensions($migration);
    }

    /** Charge les extensions dans le même ordre pour le site et les migrations. */
    private function loadConfiguredExtensions(?Migration $migration): void
    {
        $this->loadCoreExtensions($migration);
        $this->loadInstalledExtensions($migration);
    }

    /** Charger le socle obligatoire et les extensions système facultatives. */
    private function loadCoreExtensions(?Migration $migration): void
    {
        // Revalider aussi les réglages éventuellement changés depuis le constructeur.
        $this->conf->normalize();

        $this->loadExtention('plg_core', PluginCore::class, $migration, true);
        $this->loadExtention('plg_security', PluginSecurity::class, $migration, true);

        // Une extension désactivée ne reçoit ni migration, ni événement, ni route.
        if ($this->conf->core_extensions_enabled['plg_tools']) {
            $this->loadExtention('plg_tools', PluginTools::class, $migration, true);
        }

        if ($this->conf->core_extensions_enabled['plg_matrix']) {
            $this->loadExtention('plg_matrix', PluginMatrix::class, $migration, true);
        }

        // Un choix explicite prime ; sinon TyCatalog est actif seulement en DEV.
        if ($this->conf->core_extensions_enabled['plg_ty_catalog'] ?? $this->conf->dev) {
            $this->loadExtention('plg_ty_catalog', PluginTyCatalog::class, $migration, true);
        }

        // Un choix explicite prime ; sinon l'automatisation est active par défaut.
        if ($this->conf->core_extensions_enabled['plg_automation'] ?? true) {
            $this->loadExtention('plg_automation', PluginAutomation::class, $migration, true);
        }

        // Les formulaires utilisent l'automatisation quand elle est active : le
        // chargement après elle garantit que ses registres sont initialisés quand
        // les hooks de `plg_form` s'exécutent. Un formulaire reste actif sans
        // automatisation ; seule la préparation d'options ou le post-traitement
        // d'une soumission devient alors indisponible.
        if ($this->conf->core_extensions_enabled['plg_form'] ?? true) {
            $this->loadExtention('plg_form', PluginForm::class, $migration, true);
        }

        // Le suivi d'audience est chargé par défaut, mais sa collecte reste
        // désactivée dans la configuration de chaque Space. Il est chargé après
        // les formulaires pour que ses outils et son formulaire de configuration
        // soient prêts avant la template principale.
        if ($this->conf->core_extensions_enabled['plg_tracking'] ?? true) {
            $this->loadExtention('plg_tracking', PluginTracking::class, $migration, true);
        }

        // La visualisation consomme les datasets des extensions chargées. Elle
        // vient après elles pour que le hook de collecte les trouve toutes.
        if ($this->conf->core_extensions_enabled['plg_dataviz'] ?? true) {
            $this->loadExtention('plg_dataviz', PluginDataViz::class, $migration, true);
        }

        $this->loadExtention('tpl_main', TemplateMain::class, $migration, true);

        if ($this->conf->dev) {
            $this->loadExtention('plg_test', PluginTest::class, $migration, true);
        }
    }

    /**
     * Les métadonnées de toutes les extensions installées sont lues avant
     * l’instanciation. Chaque extension peut ensuite refuser de s’exécuter à
     * partir du contexte complet, sans être ajoutée à la liste des extensions.
     */
    private function loadInstalledExtensions(?Migration $migration, ?string $extensionsRoot = null): void
    {
        $definitions = [
            'plugins' => ['file' => 'Plugin.php', 'namespace' => 'YTassy\\Tycms\\Plugins', 'prefix' => 'plg_', 'type' => 'plugin'],
            'modules' => ['file' => 'Module.php', 'namespace' => 'YTassy\\Tycms\\Modules', 'prefix' => 'mod_', 'type' => 'module'],
            'templates' => ['file' => 'Template.php', 'namespace' => 'YTassy\\Tycms\\Templates', 'prefix' => 'tpl_', 'type' => 'template'],
        ];

        $records = $this->discoverInstalledExtensions($definitions, $extensionsRoot);
        $candidates = [];
        $this->installedExtensionMetadata = [];

        foreach ($records as $identifier => $record) {
            if ($record['metadata'] !== null) {
                $this->installedExtensionMetadata[$identifier] = $record['metadata'];
            }
        }

        // Le Core contrôle d’abord les bornes globales ; une extension qui ne les
        // respecte pas n’est jamais instanciée.
        foreach ($records as $identifier => $record) {
            if ($record['reason'] !== null) {
                $this->markExtensionUnavailable($identifier, $record['metadata'], $record['reason'], $record['type'], $record['folder']);
                continue;
            }

            $reason = ExtensionCompatibility::unavailabilityReason(
                $record['metadata'] ?? [],
                APP_VERSION,
                PHP_VERSION,
            );
            if ($reason !== null) {
                $this->markExtensionUnavailable($identifier, $record['metadata'], $reason, $record['type'], $record['folder']);
                continue;
            }

            $candidates[$identifier] = $record;
        }

        $instances = $this->resolveInstalledExtensionAvailability($candidates);

        // Conserver l’ordre historique : plugins, événement de préparation,
        // puis modules et templates.
        foreach ($definitions as $definition) {
            foreach ($candidates as $identifier => $record) {
                if ($record['type'] !== $definition['type']) {
                    continue;
                }
                $this->loadExtention($identifier, $record['className'], $migration, false, $instances[$identifier]);
            }

            if ($definition['type'] === 'plugin') {
                $this->callExtensionEvent('onApplicationPrepare', [$this]);
            }
        }
    }

    /**
     * @param array<string, array{file:string, namespace:string, prefix:string, type:string}> $definitions
     * @return array<string, array{identifier:string, type:string, folder:string, className:string, file:string, metadata:?array<string,mixed>, reason:?string}>
     */
    private function discoverInstalledExtensions(array $definitions, ?string $extensionsRoot = null): array
    {
        $extensionsRoot ??= APP_ROOT . '/extensions';
        $records = [];

        foreach ($definitions as $directoryName => $definition) {
            $directories = glob($extensionsRoot . '/' . $directoryName . '/*', GLOB_ONLYDIR) ?: [];

            foreach ($directories as $directory) {
                $folder = basename($directory);
                $identifier = $definition['prefix'] . StringTools::toSnakeCase($folder);
                if (isset($records[$identifier])) {
                    throw new TechException('Identifiant d’extension installé en double : ' . $identifier);
                }

                $fileName = $definition['file'];
                $record = [
                    'identifier' => $identifier,
                    'type' => $definition['type'],
                    'folder' => $folder,
                    'className' => $definition['namespace'] . '\\' . $folder . '\\' . str_replace('.php', '', $fileName),
                    'file' => $directory . '/' . $fileName,
                    'metadata' => null,
                    'reason' => null,
                ];

                try {
                    $metadata = ExtensionMetadata::read($directory . '/version.json');
                } catch (\Throwable $error) {
                    $record['reason'] = 'Métadonnées invalides : ' . $error->getMessage();
                    $records[$identifier] = $record;
                    continue;
                }

                if ($metadata['id'] !== $identifier
                    || $metadata['type'] !== $definition['type']
                    || $metadata['folder'] !== $folder) {
                    $record['reason'] = 'Métadonnées incohérentes avec le dossier installé.';
                    $records[$identifier] = $record;
                    continue;
                }

                $record['metadata'] = $metadata;
                if (!is_file($record['file'])) {
                    $record['reason'] = 'Fichier d’entrée introuvable : ' . $fileName;
                }
                $records[$identifier] = $record;
            }
        }

        return $records;
    }

    /**
     * @param array<string, array{identifier:string, type:string, folder:string, className:string, file:string, metadata:?array<string,mixed>, reason:?string}> $candidates
     * @return array<string, BaseExtension>
     */
    private function resolveInstalledExtensionAvailability(array &$candidates): array
    {
        $instances = [];

        // Une extension retirée peut être une dépendance d’une autre : réévaluer
        // les candidates avec la carte restante jusqu’à stabilisation.
        do {
            $changed = false;
            $metadataByExtension = [];
            foreach ($candidates as $identifier => $record) {
                $metadataByExtension[$identifier] = $record['metadata'] ?? [];
            }

            foreach ($candidates as $identifier => $record) {
                if (!isset($instances[$identifier])) {
                    try {
                        require_once $record['file'];
                        if (!class_exists($record['className'])) {
                            throw new TechException('Classe d’extension introuvable : ' . $record['className']);
                        }
                        $instances[$identifier] = new $record['className']($this);
                    } catch (\Throwable $error) {
                        $this->markExtensionUnavailable(
                            $identifier,
                            $record['metadata'],
                            'Initialisation impossible : ' . $error->getMessage(),
                            $record['type'],
                            $record['folder'],
                        );
                        unset($candidates[$identifier]);
                        $changed = true;
                        continue;
                    }
                }

                $context = new ExtensionRuntimeContext(
                    cmsVersion: APP_VERSION,
                    phpVersion: PHP_VERSION,
                    phpVersionId: PHP_VERSION_ID,
                    isDevRelease: APP_VERSION === 'dev',
                    supportedApiVersions: ExtensionCompatibility::SUPPORTED_API_VERSIONS,
                    ownMetadata: $record['metadata'] ?? [],
                    extensions: $metadataByExtension,
                    coreExtensions: array_keys($this->coreExtensionIds),
                );

                try {
                    $reason = $instances[$identifier]->getUnavailabilityReason($context);
                } catch (\Throwable $error) {
                    $reason = 'Erreur lors de la vérification de disponibilité : ' . $error->getMessage();
                }

                if ($reason !== null) {
                    if (trim($reason) === '') {
                        $reason = 'L’extension refuse de s’exécuter sans indiquer de motif.';
                    }
                    $this->markExtensionUnavailable($identifier, $record['metadata'], $reason, $record['type'], $record['folder']);
                    unset($candidates[$identifier]);
                    $changed = true;
                }
            }
        } while ($changed);

        return $instances;
    }

    /** @param array<string, mixed>|null $metadata */
    private function markExtensionUnavailable(
        string $identifier,
        ?array $metadata,
        string $reason,
        string $type,
        string $folder,
    ): void {
        $this->unavailableExtensions[$identifier] = [
            'identifier' => $identifier,
            'metadata' => $metadata,
            'reason' => $reason,
            'type' => $type,
            'folder' => $folder,
        ];

        $this->getLogger()->log(
            'WARNING',
            'extensions',
            'EXTENSION_UNAVAILABLE',
            'Une extension installée n’est pas chargée.',
            [
                'extension_id' => $identifier,
                'extension_type' => $type,
                'extension_folder' => $folder,
                'extension_version' => $metadata['version'] ?? null,
                'api_version' => $metadata['api_version'] ?? null,
                'reason' => $reason,
            ],
        );
    }

    private function loadExtention(
        string $extentionFullName,
        string $className,
        ?Migration $migration,
        bool $isCore = false,
        ?BaseExtension $extension = null,
    ): BaseExtension {
        // Refuser la collision avant tout constructeur ou migration de l'extension entrante.
        if (array_key_exists($extentionFullName, $this->extensions)) {
            throw new TechException(sprintf(
                'Duplicate extension identifier "%s": "%s" is already loaded; cannot load "%s".',
                $extentionFullName, $this->extensions[$extentionFullName]::class, $className,
            ));
        }

        // Enregistrer uniquement une nouvelle extension, puis appliquer ses migrations.
        $obj = $extension ?? new $className($this);
        $this->extensions[$extentionFullName] = $obj;

        // L'origine est fixée par ce chargeur, pas par la classe ni par l'interface.
        if ($isCore) {
            $this->coreExtensionIds[$extentionFullName] = true;
        }

        $migration?->runMigrations($extentionFullName, $obj);

        return $obj;
    }

    public function callExtensionEvent(string $eventName, array $params = []): array
    {
        $res = [];

        foreach ($this->extensions as $extName => $extension) {
            if (method_exists($extension, $eventName)) {
                $res[$extName] = call_user_func_array([$extension, $eventName], $params);
            }
        }

        return $res;
    }

    public function executeAndGetResponse(): Response
    {
        try {
            $this->callExtensionEvent('onBeforeResolveRoute', [$this]);

            $route = $this->router->resolve($this->request);
            $this->route = $route;
            
            if ($route == null) {
                // Une extension peut fournir une redirection ou une autre
                // réponse avant la 404 normale. Le premier Response gagne ;
                // les hooks suivants ne sont pas appelés inutilement.
                foreach ($this->extensions as $extension) {
                    if (!method_exists($extension, 'onRouteNotFound')) continue;

                    $fallbackResponse = $extension->onRouteNotFound();
                    if ($fallbackResponse instanceof Response) {
                        return $fallbackResponse;
                    }
                }

                ErrorPages::printErrorPageAndExit("Page introuvable",
                    "Cette page est introuvable sur le site.", 404, $this->conf);
            }

            $this->callExtensionEvent('onAfterResolveRoute', [ $route ]);

            // Build runner
            $runner = new ApplicationRouteRunner($this);

            // Run
            return $runner->run($route);

        } catch (ExceptionResponse $ex) {
            $this->getLogger()->capture($ex);
            return $ex->getResponse();
        } catch(\Throwable $ex) {
            $this->getLogger()->capture($ex);

            // Une route API déjà résolue ne doit jamais recevoir une page HTML.
            if ($this->route?->isApi) {
                return new ApiResponse([
                    'error' => true,
                    'is_message' => true,
                    'message_level' => RespLevel::DANGER,
                    'message' => 'Une erreur interne est survenue. Consultez les journaux.',
                ], 500);
            }

            ErrorPages::printErrorPageAndExit("Erreur dans l'application", "Une erreur innatendue est survenue. Contactez le Webmaster", 500, $this->conf, $ex);
        }
    }

    public function sendResponse(Response $response)
    {
        // Build runner
        $runner = new ApplicationRouteRunner($this);

        // Send Response
        try {
            $runner->sendResponse($response);
        } catch (\Throwable $error) {
            $this->getLogger()->capture($error);
            throw $error;
        }
    }
    
    /**
     * Associer un contrat public à son implémentation interne.
     *
     * Le framework ne connaît pas les types de l’API : le contrat et
     * l’implémentation restent des noms de classes fournis par l’amorçage.
     *
     * @param class-string $contract
     * @param class-string<BaseApplicationItem> $implementation
     */
    public function bindExtensionService(string $contract, string $implementation): void
    {
        if (!interface_exists($contract)) {
            throw new TechException('Contrat d’extension inconnu : ' . $contract);
        }

        if (!class_exists($implementation)
            || !is_subclass_of($implementation, BaseApplicationItem::class)
            || !is_subclass_of($implementation, $contract)) {
            throw new TechException('Implémentation invalide pour le contrat d’extension : ' . $contract);
        }

        $current = $this->extensionServiceBindings[$contract] ?? null;
        if ($current !== null && $current !== $implementation) {
            throw new TechException('Contrat d’extension déjà lié à une autre implémentation : ' . $contract);
        }

        $this->extensionServiceBindings[$contract] = $implementation;
    }

    /**
     * Résoudre un service public, sans exposer sa classe concrète à l’appelant.
     *
     * L’instance est partagée pour la requête, comme les autres services.
     *
     * @param class-string $contract
     */
    public function getExtensionService(string $contract): object
    {
        $implementation = $this->extensionServiceBindings[$contract] ?? null;
        if ($implementation === null) {
            throw new TechException('Service d’extension non lié : ' . $contract);
        }

        $service = $this->getOrAddSharedExtensionsClass($implementation);
        if (!$service instanceof $contract) {
            throw new TechException('Le service résolu ne correspond pas au contrat demandé : ' . $contract);
        }

        return $service;
    }

    /**
     * @template T of BaseApplicationItem
     * @param class-string<T> $classeName
     * @return T
     */
    public function getOrAddSharedExtensionsClass(string $classeName) : BaseApplicationItem {
        
        $obj = $this->sharedExtensionsClasses[$classeName] ?? null;
        if ($obj == null) {
            $obj = new $classeName($this);
            $this->sharedExtensionsClasses[$classeName] = $obj;
        }
        
        return $obj;
    }

}
