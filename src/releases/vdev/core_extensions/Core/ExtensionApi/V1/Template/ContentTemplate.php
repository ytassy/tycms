<?php

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template;

class ContentTemplate
{

	public function __construct(
        private readonly string $html,
		public readonly bool $container = false,
        public readonly bool $containerFluid = false,
        public readonly VueMode $vueMode = VueMode::FULL_BODY,
        /** Titre affiché par la template, déjà localisé. */
        public readonly ?string $title = null,
        /** Fil d'Ariane éventuel, indépendant du titre. */
        public readonly ?Breadcrumb $breadcrumb = null,
        /**
         * Titre affiché ou non dans le sous-header de la template.
         *
         * Le titre reste utilisé pour l'onglet du navigateur : une page qui
         * affiche déjà son titre dans son contenu demande seulement de ne pas
         * le répéter au-dessus.
         */
        public readonly bool $showSubHeaderTitle = true,
    ) {
    }

    public function getHtml(bool $withContainer = true): string{

        if ($withContainer && $this->container) {
            return '<div class="' . ($this->containerFluid ? 'container-fluid' : 'container') . '">'
             . $this->html . '</div>';
        }

        return $this->html;
    }

    public function getHtmlWithContainer(): string{

        return $this->html;
    }

	
}
