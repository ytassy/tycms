import { createApp, createStaticVNode, defineAsyncComponent, h } from 'vue'
import { resolveRiaPage } from './application/extensionRegistry.js'
import { createRouter, createWebHashHistory } from 'vue-router'
import App from './App.vue'
import { applicationKey, getPageApplication } from './application/context'
import { parseBootstrap } from './application/bootstrap'
import { createLanguageI18n } from './application/language'
import { registerStores } from './application/stores'
import { registerDirectives } from './application/directives'
import { registerGlobalComponents } from './application/registerGlobalComponents'
import { registerMixin } from './application/mixin'
import { mountPublicPageComponents, registerPublicPageComponent } from './application/publicPageRegistry'
import { mountTestimonials } from './components/features/testimonials/testimonialsCarousel.js'
import './scss/main.scss'
import { loadPageComponentPlugins } from './components/administrator/pages/pluginEntries.js'
import { getAdminPages } from './application/adminPageRegistry.js'
import { ADMIN_PAGE_PATHS } from './application/adminPagePaths.js'
import { mountMermaidComponents } from './components/common/mermaid/mount.js'
import { installPageImageLightbox } from './components/features/imageLightbox/imageLightbox'
import { mountSecureVideos, unmountSecureVideos } from './components/common/secureVideoMount.js'

await loadPageComponentPlugins()

const roots = document.querySelectorAll('[data-vue-app]')

document.onkeydown = function(e) {
	if (e.ctrlKey && e.key.toLowerCase() === 's') {
		e.preventDefault()
		document.querySelector('.ctrl-s')?.click()
		return
	}
	if (e.key === 'Escape') {
		// A confirmation can sit above an editor: only act on the front window.
		if (document.querySelector('.popover.show')) return
		const windows = [...document.querySelectorAll('.modal-backdrop')]
		const front = windows.reduce((top, window) =>
			!top || Number(getComputedStyle(window).zIndex) >= Number(getComputedStyle(top).zIndex) ? window : top, null)
		const scope = front ?? document
		const openMenu = [...scope.querySelectorAll('.dropdown-menu.show')].at(-1)
		const menuButton = openMenu?.closest('.dropdown')?.querySelector(':scope > button.esc')
		if (openMenu && !menuButton) return
		const buttons = [...scope.querySelectorAll('.esc')]
		const button = (menuButton && !menuButton.disabled ? menuButton : null)
			?? buttons.reverse().find(element => !element.disabled && element.getClientRects().length)
		if (button) {
			button.click()
			return false
		}
	}
};

if (roots.length > 0) {
	const globalConfiguration = parseBootstrap(
		document.getElementById('app-bootstrap'),
		'global',
	)
	// Un seul contexte et une seule Pinia pour toutes les racines de la page.
	const application = getPageApplication(globalConfiguration)
	const pageModules = import.meta.glob('./pages/**/*.vue')

	roots.forEach((root) => {
		const bootstrapId = root.dataset.bootstrapId ?? null
		let pageName = root.dataset.component;
		
		if (pageName == null || pageName == '') pageName = 'empty';

		const extensionPage = resolveRiaPage(pageName)
		const loadPage = pageModules[`./pages/${pageName}.vue`]

		if (!loadPage && !extensionPage) {
			throw new Error(`Composant Vue introuvable : ${pageName}`)
		}

		let pageProps = {};

		if (bootstrapId != null) pageProps = parseBootstrap(
			document.getElementById(`app-bootstrap-${bootstrapId}`),
			`props de ${pageName}`,
		)
		
		// Capturer le HTML serveur avant que le montage ne vide la racine.
		// Il reste statique : aucune expression Vue issue du HTML n'est exécutée.
		const initialHtml = root.innerHTML
		const initialNodeCount = root.childNodes.length
		const pageComponent = loadPage ? defineAsyncComponent(loadPage) : extensionPage
		const app = createApp({
			beforeUnmount() {
				// Libérer les lecteurs montés dans le HTML avant son retrait du DOM.
				unmountSecureVideos(root)
			},
			render: () => h(App, { pageComponent, pageProps }, {
				default: () => initialNodeCount > 0
					? createStaticVNode(initialHtml, initialNodeCount)
					: [],
			}),
		})
		// Le routage par fragment ne concerne que la racine d'administration.
		if (pageName === 'administrator/index') {
			// Le routeur ne rend aucun composant : App choisit l'écran à partir du
			// fragment. Le composant vide satisfait Vue Router sans ajouter de rendu.
			const routePlaceholder = { render: () => null }
			// Les pages d'extension sont des routes du shell : le composant est
			// monté par App à partir de l'identifiant de page porté par la route.
			const extensionRoutes = getAdminPages().map(page => ({
				path: page.route,
				name: page.routeName,
				component: routePlaceholder,
				meta: { adminPageId: page.id },
			}))
			// Chaque page Core a son URL de groupe. Les anciennes URL à un seul
			// segment restent servies par la route admin-page puis redirigées.
			// Menus, Espaces et SSO gèrent leurs sous-écrans par URL, comme Formulaires et Dataviz.
			const corePageRoutes = Object.entries(ADMIN_PAGE_PATHS)
				.filter(([page]) => !['dataviz', 'menus', 'spaces', 'sso_providers'].includes(page))
				.map(([page, path]) => ({
					path,
					name: `admin-page-${page.replace(/_/g, '-')}`,
					component: routePlaceholder,
					meta: { page },
				}))
			app.use(createRouter({
				history: createWebHashHistory(),
				routes: [
					...extensionRoutes,
					...corePageRoutes,
					{ path: '/content/menus', name: 'admin-menus', component: routePlaceholder, meta: { page: 'menus' } },
					{ path: '/content/menus/new', name: 'admin-menu-new', component: routePlaceholder, meta: { page: 'menus' } },
					{ path: '/content/menus/:menuId(\\d+)/edit', name: 'admin-menu-edit', component: routePlaceholder, meta: { page: 'menus' } },
					{ path: '/content/menus/:menuId(\\d+)/items/new', name: 'admin-menu-item-new', component: routePlaceholder, meta: { page: 'menus' } },
					{ path: '/content/menus/:menuId(\\d+)/items/:itemId(\\d+)/edit', name: 'admin-menu-item-edit', component: routePlaceholder, meta: { page: 'menus' } },
					{ path: '/content/menus/:menuId(\\d+)', name: 'admin-menu-items', component: routePlaceholder, meta: { page: 'menus' } },
					{ path: '/administration/spaces', name: 'admin-spaces', component: routePlaceholder, meta: { page: 'spaces' } },
					{ path: '/administration/spaces/new', name: 'admin-space-new', component: routePlaceholder, meta: { page: 'spaces' } },
					{ path: '/administration/spaces/:spaceId(\\d+)/edit', name: 'admin-space-edit', component: routePlaceholder, meta: { page: 'spaces' } },
					{ path: '/administration/sso', name: 'admin-sso-providers', component: routePlaceholder, meta: { page: 'sso_providers' } },
					{ path: '/administration/sso/new', name: 'admin-sso-provider-new', component: routePlaceholder, meta: { page: 'sso_providers' } },
					{ path: '/administration/sso/:providerId(\\d+)/edit', name: 'admin-sso-provider-edit', component: routePlaceholder, meta: { page: 'sso_providers' } },
					{ path: '/content/pages/:pageId(\\d+)/edit', name: 'admin-page-edit', component: routePlaceholder, meta: { page: 'pages' } },
					{ path: '/content/forms/:formId(\\d+)/edit', alias: '/forms/:formId(\\d+)/edit', name: 'admin-form-edit', component: routePlaceholder, meta: { page: 'forms' } },
					{ path: '/content/forms/:formId(\\d+)/responses', alias: '/forms/:formId(\\d+)/responses', name: 'admin-form-responses', component: routePlaceholder, meta: { page: 'forms' } },
					{ path: '/content/dataviz', redirect: { name: 'admin-dataviz-dashboards' } },
					{ path: '/content/dataviz/datasets', alias: '/dataviz/datasets', name: 'admin-dataviz-datasets', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/content/dataviz/datasets/new', alias: '/dataviz/datasets/new', name: 'admin-dataviz-dataset-new', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/content/dataviz/datasets/:datasetId(\\d+)/edit', alias: '/dataviz/datasets/:datasetId(\\d+)/edit', name: 'admin-dataviz-dataset-edit', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/content/dataviz/charts', alias: '/dataviz/charts', name: 'admin-dataviz-charts', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/content/dataviz/charts/new', alias: '/dataviz/charts/new', name: 'admin-dataviz-chart-new', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/content/dataviz/charts/:chartId(\\d+)/edit', alias: '/dataviz/charts/:chartId(\\d+)/edit', name: 'admin-dataviz-chart-edit', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/content/dataviz/dashboards', alias: '/dataviz/dashboards', name: 'admin-dataviz-dashboards', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/content/dataviz/dashboards/new', alias: '/dataviz/dashboards/new', name: 'admin-dataviz-dashboard-new', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/content/dataviz/dashboards/:dashboardId(\\d+)/edit', alias: '/dataviz/dashboards/:dashboardId(\\d+)/edit', name: 'admin-dataviz-dashboard-edit', component: routePlaceholder, meta: { page: 'dataviz' } },
					{ path: '/dataviz', redirect: { name: 'admin-dataviz-dashboards' } },
					{ path: '/:page?', name: 'admin-page', component: routePlaceholder },
					{ path: '/:pathMatch(.*)*', name: 'admin-unknown', component: routePlaceholder },
				],
			}))
		}

		app.use(createLanguageI18n(globalConfiguration))
		registerStores(app, application)

		app.provide(applicationKey, application)
		registerDirectives(app, application)
		registerMixin(app, application)
		registerGlobalComponents(app)
		app.mount(root)
	})
}

// Activer seulement les balises sec_video avec leurs deux props statiques.
// Le HTML PHP fonctionne aussi sur les pages sans racine applicative Vue.
mountSecureVideos()

registerPublicPageComponent('core/my-account', defineAsyncComponent(() => import('./components/page/MyAccount.vue')))
registerPublicPageComponent('core/mfa', defineAsyncComponent(() => import('./components/page/Mfa.vue')))
registerPublicPageComponent('core/mfa-challenge', defineAsyncComponent(() => import('./components/page/MfaChallenge.vue')))
registerPublicPageComponent('core/authentication', defineAsyncComponent(() => import('./components/page/Authentication.vue')))
registerPublicPageComponent('core/space-switch', defineAsyncComponent(() => import('./components/page/SpaceSwitch.vue')))
registerPublicPageComponent('core/audio', defineAsyncComponent(() => import('./components/page/AudioPlayer.vue')))
registerPublicPageComponent('core/automation-button', defineAsyncComponent(() => import('./components/page/AutomationButton.vue')))
registerPublicPageComponent('core/notification-bell', defineAsyncComponent(() => import('./components/page/NotificationBell.vue')))
registerPublicPageComponent('core/notification-preferences', defineAsyncComponent(() => import('./components/page/NotificationPreferences.vue')))
registerPublicPageComponent('form/user-form', defineAsyncComponent(() => import('./components/page/UserForm.vue')))
registerPublicPageComponent('dataviz/dashboard', defineAsyncComponent(() => import('./components/page/DatavizDashboard.vue')))
mountPublicPageComponents()
mountMermaidComponents()
document.addEventListener('click', (event) => {
	const trigger = event.target instanceof Element ? event.target.closest('[data-tycms-print]') : null
	if (!trigger) return
	event.preventDefault()
	window.print()
})
installPageImageLightbox()
mountTestimonials()
