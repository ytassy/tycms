<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Frontend;

use DirectoryIterator;
use RuntimeException;
use Throwable;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;
use YTassy\Tycms\Tools\HtmlTools;

/**
 * Ajoute les scripts JavaScript d'un dossier public choisi par le ROOT.
 *
 * Le dossier vit dans la racine publique, hors de la racine des médias et hors
 * de l'écran Médias : il est créé et géré par l'administrateur du serveur. Ce
 * helper ne fait que lire des noms de fichiers et produire des balises ; il
 * n'écrit, ne déplace et ne supprime jamais un fichier. Aucun écran du CMS ne
 * peut donc renommer ou retirer ce dossier à l'insu de sa configuration.
 */
class CustomScriptsHelper extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    /** Clé du paramètre dans la configuration du plugin Core. */
    public const CONFIG_KEY = 'custom_js_directory';

    private const MAX_DIRECTORY_LENGTH = 200;

    /** Balises préparées une fois pour la page courante. */
    private ?string $tags = null;
    private bool $prepared = false;

    public function __construct(
        BaseApplicationItem|Application $app,
        private readonly ?string $publicRoot = null,
    ) {
        parent::__construct($app);
    }

    /**
     * Prépare les balises pour la page HTML courante.
     *
     * Appelée après la résolution de la route, elle évite de relire la
     * configuration pendant le rendu de la template. Un dossier invalide ne
     * doit jamais empêcher l'affichage : il est journalisé puis ignoré.
     */
    public function prepare(): void
    {
        if ($this->prepared) {
            return;
        }
        $this->prepared = true;
        $this->tags = '';

        $request = $this->request;
        if ($request === null || !$request->isHtmlExpected() || str_starts_with($request->path, '/administrator')) {
            return;
        }

        $spaceId = null;

        try {
            $spaceId = (int) $this->coreSpaceHelper->getCurrentSpace()->id;
            $directory = $this->plgCoreParams($spaceId)[self::CONFIG_KEY] ?? '';

            if (!is_string($directory) || trim($directory) === '') {
                return;
            }

            $this->tags = $this->tagsForDirectory($directory);
        } catch (Throwable) {
            // Le contexte du journal n'accepte que des champs techniques bornés :
            // le chemin et la cause brute restent hors des journaux.
            $this->logWarning(
                'Le dossier de scripts personnalisés est introuvable ou invalide.',
                ['space_id' => $spaceId, 'source' => 'custom_js'],
                'CORE_CUSTOM_JS_DIRECTORY_INVALID',
                'frontend',
            );
        }
    }

    /** Balises déjà préparées, ou chaîne vide. */
    public function tags(): string
    {
        $this->prepare();

        return $this->tags ?? '';
    }

    /**
     * Valide un dossier avant son enregistrement en configuration.
     *
     * Le chemin normalisé est retourné pour être stocké sous une forme stable.
     * Une valeur vide désactive les scripts.
     */
    public function validateDirectory(string $directory): string
    {
        $relative = $this->normalizeDirectory($directory);
        if ($relative === '') {
            return '';
        }

        $this->resolveDirectory($relative);

        return $relative;
    }

    /**
     * Construit les balises des fichiers .js du dossier demandé.
     *
     * Utilisé par la préparation de page et par les tests ; une erreur de
     * dossier remonte ici pour que l'appelant décide de la journaliser.
     */
    public function tagsForDirectory(string $directory): string
    {
        $relative = $this->normalizeDirectory($directory);
        if ($relative === '') {
            return '';
        }

        $resolved = $this->resolveDirectory($relative);
        $files = $this->listScriptFiles($resolved);
        if ($files === []) {
            return '';
        }

        $baseUrl = '/' . implode('/', array_map('rawurlencode', explode('/', $relative))) . '/';
        $tags = '';

        foreach ($files as $name) {
            $version = (int) filemtime($resolved . DIRECTORY_SEPARATOR . $name);
            $url = $baseUrl . rawurlencode($name) . '?v=' . $version;

            // Les suffixes reprennent la convention de l'ancien import Joomla :
            // un module est déjà différé, un fichier .defer.js ne bloque pas le parse.
            // Les deux ordres `.module.defer.js` et `.defer.module.js` restent admis.
            $lowerName = strtolower($name);
            $attributes = '';
            if (str_ends_with($lowerName, '.module.js') || str_ends_with($lowerName, '.module.defer.js')) {
                $attributes = ' type="module"';
            } elseif (str_ends_with($lowerName, '.defer.js') || str_ends_with($lowerName, '.defer.module.js')) {
                $attributes = ' defer';
            }

            $tags .= '<script src="' . HtmlTools::escape($url) . '"' . $attributes . '></script>' . "\n";
        }

        return $tags;
    }

    /** @return array<string, mixed> */
    private function plgCoreParams(int $spaceId): array
    {
        $configs = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId]);

        return (array) ($configs['plg_core'][$spaceId]->params ?? []);
    }

    /**
     * Normalise un chemin relatif simple.
     *
     * Seuls des segments ASCII sans point initial sont admis : `..`, les
     * chemins absolus, les fichiers cachés et les URL ne peuvent pas désigner
     * un dossier public.
     */
    private function normalizeDirectory(string $directory): string
    {
        $directory = trim(str_replace('\\', '/', $directory));
        if ($directory === '') {
            return '';
        }
        if (strlen($directory) > self::MAX_DIRECTORY_LENGTH) {
            throw new RuntimeException('Le chemin du dossier de scripts est trop long.');
        }

        $directory = trim($directory, '/');
        if ($directory === '' || str_contains($directory, "\0")) {
            throw new RuntimeException('Le dossier public racine ne peut pas être utilisé.');
        }

        $segments = explode('/', $directory);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $segment) !== 1) {
                throw new RuntimeException('Le chemin du dossier de scripts est invalide.');
            }
        }

        return implode('/', $segments);
    }

    /**
     * Résout le dossier réel et vérifie les deux périmètres de sécurité :
     * la racine publique et l'absence de recouvrement avec les médias.
     */
    private function resolveDirectory(string $relative): string
    {
        $root = $this->publicRootPath();
        $candidate = $root;

        foreach (explode('/', $relative) as $segment) {
            $candidate .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($candidate)) {
                throw new RuntimeException('Les liens symboliques ne sont pas pris en charge pour les scripts.');
            }
        }

        $resolved = realpath($candidate);
        if ($resolved === false || !is_dir($resolved) || !is_readable($resolved)) {
            throw new RuntimeException('Le dossier de scripts est introuvable ou illisible.');
        }
        if (!str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Le dossier de scripts doit rester dans la racine publique.');
        }

        $this->assertOutsideMediaRoot($resolved);

        return $resolved;
    }

    /**
     * Refuse tout recouvrement avec la racine des médias.
     *
     * L'écran Médias peut renommer ou déplacer ses dossiers. Empêcher la
     * déclaration d'un dossier qui y appartient évite qu'une opération média
     * casse silencieusement la liste des scripts. Un dossier parent des médias
     * est refusé pour la même raison.
     */
    private function assertOutsideMediaRoot(string $resolved): void
    {
        $mediaRoot = realpath($this->app->getMediasRoot());
        if ($mediaRoot === false) {
            return;
        }

        if ($this->isWithinPath($resolved, $mediaRoot) || $this->isWithinPath($mediaRoot, $resolved)) {
            throw new RuntimeException('Le dossier de scripts ne peut pas être un dossier de médias.');
        }
    }

    private function publicRootPath(): string
    {
        $root = $this->publicRoot ?? APP_ROOT . '/public';
        $resolved = realpath($root);

        if ($resolved === false || !is_dir($resolved)) {
            throw new RuntimeException('La racine publique du site est introuvable.');
        }

        return $resolved;
    }

    /** @return list<string> */
    private function listScriptFiles(string $directory): array
    {
        $names = [];

        foreach (new DirectoryIterator($directory) as $item) {
            if ($item->isDot() || $item->isLink() || !$item->isFile() || !$item->isReadable()) {
                continue;
            }

            $name = $item->getFilename();
            if (str_starts_with($name, '.')
                || strtolower((string) pathinfo($name, PATHINFO_EXTENSION)) !== 'js') {
                continue;
            }

            $names[] = $name;
        }

        // Ordre naturel stable : 2.js avant 10.js, et un départage exact pour
        // éviter de dépendre de l'ordre du système de fichiers.
        usort($names, static function (string $left, string $right): int {
            $order = strnatcasecmp($left, $right);

            return $order !== 0 ? $order : strcmp($left, $right);
        });

        return $names;
    }

    private function isWithinPath(string $path, string $root): bool
    {
        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
