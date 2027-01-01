/** Dépendances dont le navigateur doit partager une seule instance. */
export const sharedModules = ['vue', 'pinia', 'vue-i18n', 'vue-router', '@tycms/api', '@tycms/api/v1'];

// Ces identifiants URL sont remappés localement par l'Import Map, sans appel réseau.
export const sharedModuleUrl = (name) => `https://esm.tycms.invalid/${name}`;

/** Vite 8 réécrit les imports en DEV : une URL externe reste remappable par le navigateur. */
export function sharedEsmPlugin() {
    let development = false;

    return {
        name: 'tycms-shared-esm',
        enforce: 'pre',
        configResolved(config) { development = config.command === 'serve'; },
        config() {
            return {
                // Les modules partagés sont exclus du pré-bundling : leur résolution
                // est prise en charge par `resolveId`, qui les rend externes.
                optimizeDeps: { exclude: sharedModules },
                build: { rolldownOptions: { external: sharedModules } },
            };
        },
        resolveId(id) {
            if (sharedModules.includes(id)) {
                return { id: development ? sharedModuleUrl(id) : id, external: true };
            }
        },
    };
}
