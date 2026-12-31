<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\VueMode;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitCoreServices;
use YTassy\Tycms\Exceptions\TechException;
use YTassy\Tycms\Tools\StringTools;

class BaseView extends BaseApplicationItem
{
    use TraitCoreServices;

    public function __construct(
        BaseApplicationItem $app,
        public readonly bool $container = true,
        public readonly bool $containerFluid = false,
        public readonly VueMode $vueMode = VueMode::FULL_BODY,
        /** Titre de page porté par la vue, déjà localisé. */
        public readonly ?string $title = null,
        /** Fil d'Ariane porté par la vue, ou fourni par le contrôleur. */
        public readonly ?Breadcrumb $breadcrumb = null,
    ) {
        parent::__construct($app);
    }

    /** Donne le Path du fichier de template ; cette méthode peut être surchargée. */
    protected function getTemplatePath()
    {
        return $this->_classDir . '/tmpl/' . StringTools::toSnakeCase($this->_classFileName);
    }

    public function render(): string
    {
        $tmplFile = $this->getTemplatePath();

        if (!file_exists($tmplFile)) {
            throw new TechException('Template file not found for View ' . get_class($this));
        }

        // Exécution de la template
        return (function (string $fichier, array $variables): string {
            extract($variables, EXTR_SKIP);

            ob_start();
            include $fichier;

            return ob_get_clean();
        })($tmplFile, array_merge(get_object_vars($this), [
            '_' => fn(?string $code = null): string => $this->translate($code),
        ]));
    }

    protected function translate(?string $code = null): string
    {
        return $this->coreServices->languages()->translate($code);
    }
}
