<template>
    <div class="administrator-page d-flex">
        <aside v-if="!editorMode" class="administrator-menu flex-shrink-0"
            :class="{ 'administrator-menu--open': menuOpen, 'administrator-menu--rail': railMode }">
            <!-- Une seule ligne sur petit écran : le panneau s'ouvre à la demande.
                 Sur grand écran, ce bouton est masqué et le panneau reste déplié. -->
            <button type="button" class="administrator-menu-toggle"
                :aria-expanded="menuOpen" aria-controls="administrator-menu-body"
                @click="toggleMenu">
                <span>Menu administration</span>
                <i class="fa-solid" :class="menuOpen ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
            </button>

            <div id="administrator-menu-body" class="administrator-menu-body">
                <div class="administrator-menu-brand">
                    <span class="administrator-menu-brand-icon fa-solid fa-shield-halved" aria-hidden="true"></span>
                    <div class="administrator-menu-brand-text">
                        <strong>Administration</strong>
                        <small>{{ spaceTitle || 'TyCMS' }}</small>
                    </div>
                    <button type="button" class="administrator-menu-collapse"
                        :aria-label="railMode ? 'Déplier le menu' : 'Réduire le menu'"
                        :title="railMode ? 'Déplier le menu' : 'Réduire le menu'"
                        @click="toggleRail">
                        <i class="fa-solid" :class="railMode ? 'fa-angles-right' : 'fa-angles-left'" aria-hidden="true"></i>
                    </button>
                </div>

                <nav class="administrator-menu-nav" aria-label="Navigation de l’administration" @click="closeMenuOnNavigation">
                    <router-link class="menu-item administrator-menu-dashboard"
                        :class="{active: page === 'dashboard'}"
                        :aria-current="page === 'dashboard' ? 'page' : undefined"
                        :title="railMode ? 'Tableau de bord' : null"
                        :to="{ path: '/dashboard' }">
                        <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i>
                        <span>Tableau de bord</span>
                    </router-link>

                    <section v-for="menu in allMenus" :key="menu.id" class="administrator-menu-group">
                        <!-- En rail, les entrées sont toujours déployées : le titre devient une étiquette. -->
                        <button v-if="!railMode" type="button" class="administrator-menu-title"
                            :aria-expanded="isSectionOpen(menu)"
                            :aria-controls="`administrator-menu-${menu.id}`"
                            @click="toggleSection(menu)">
                            <span>{{ menu.title }}</span>
                            <i class="fa-solid" :class="isSectionOpen(menu) ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
                        </button>
                        <p v-else class="administrator-menu-group-rail-title" :title="menu.title">{{ menu.title }}</p>

                        <div v-show="railMode || isSectionOpen(menu)" :id="`administrator-menu-${menu.id}`" class="administrator-menu-items">
                            <template v-for="item in menu.items" :key="item.id ?? item.page ?? item.pageId">
                                <a v-if="item.href" class="menu-item" :href="item.href" :title="railMode ? item.label : null">
                                    <i v-if="item.icon" :class="item.icon" aria-hidden="true"></i>
                                    <i v-else-if="railMode" class="fa-solid fa-circle administrator-menu-rail-fallback" aria-hidden="true"></i>
                                    <span>{{ item.label }}</span>
                                </a>
                                <router-link v-else class="menu-item"
                                    :class="{active: item.pageId ? item.pageId === adminPageId : item.page === page}"
                                    :aria-current="(item.pageId ? item.pageId === adminPageId : item.page === page) ? 'page' : undefined"
                                    :title="railMode ? item.label : null"
                                    :to="item.pageId ? { name: item.routeName } : menuTarget(item)">
                                    <i v-if="item.icon" :class="item.icon" aria-hidden="true"></i>
                                    <i v-else-if="railMode" class="fa-solid fa-circle administrator-menu-rail-fallback" aria-hidden="true"></i>
                                    <span>{{ item.label }}</span>
                                </router-link>
                            </template>
                        </div>
                    </section>
                </nav>
            </div>
        </aside>

        <div class="administrator-main flex-grow-1 d-flex flex-column">
            <header v-if="!editorMode" class="administrator-topbar d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <div class="administrator-topbar-title h4 mb-0">{{ currentTitle }}</div>
                    <small class="text-body-secondary">{{ currentSectionTitle }}</small>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span v-if="spaceTitle" class="badge text-bg-light">{{ spaceTitle }}</span>
                </div>
            </header>

            <div class="administrator-content flex-grow-1" :class="{ 'administrator-content--editor': editorMode }">
                <component v-if="adminPage" :is="adminPage.component" :key="`${adminPageId}:${$route.fullPath}`" v-bind="adminPage.props" />
                <dashboard v-if="page == 'dashboard'" :groups="dashboardGroups" :can-check-updates="availablePages.includes('system_updates')" />
                <info_system v-if="page == 'system_information'" mode="information" :key="page"></info_system>
                <system_updates v-if="page == 'system_updates'"></system_updates>
                <extensions v-if="page == 'system_extensions'" mode="system"></extensions>
                <info_system v-if="page == 'system_works'" mode="works" :key="page"></info_system>
                <redirects v-if="page == 'system_redirects'" :active="true"></redirects>
                <journal v-if="page == 'journal'"></journal>
                <extensions v-if="page == 'admin_extensions'" mode="settings"></extensions>
                <ty_catalog v-if="page == 'ty_catalog'"></ty_catalog>
                <automation v-if="page == 'automation'"></automation>
                <forms v-if="page == 'forms'"></forms>
                <dataviz v-if="page == 'dataviz'"></dataviz>
                <users v-if="page == 'users'"></users>
                <user_assignments v-if="page == 'user_assignments'"></user_assignments>
                <user_groups v-if="page == 'user_groups'"></user_groups>
                <roles v-if="page == 'roles'"></roles>
                <spaces v-if="page == 'spaces'"></spaces>
                <languages v-if="page == 'languages'"></languages>
                <email_templates v-if="page == 'email_templates'" ref="emailTemplatesPage"></email_templates>
                <admin_ai v-if="page == 'ai'" ref="aiPage"></admin_ai>
                <sso_providers v-if="page == 'sso_providers'"></sso_providers>
                <service_accounts v-if="page == 'service_accounts'"></service_accounts>
                <pages v-if="page == 'pages'" ref="pagesPage" @workspace-change="editorOpen = $event"></pages>
                <menus v-if="page == 'menus'"></menus>
                <medias v-if="page == 'medias'"></medias>
                <fonts v-if="page == 'fonts'"></fonts>
            </div>
        </div>
    </div>
</template>

<script>

import dashboard from '../../components/administrator/dashboard/index.vue'
import info_system from '../../components/administrator/infos_system/index.vue'
import users from '../../components/administrator/users/index.vue'
import user_assignments from '../../components/administrator/user_assignments/index.vue'
import user_groups from '../../components/administrator/user_groups/index.vue'
import roles from '../../components/administrator/roles/index.vue'
import spaces from '../../components/administrator/spaces/index.vue'
import languages from '../../components/administrator/languages/index.vue'
import email_templates from '../../components/administrator/email_templates/index.vue'
import admin_ai from '../../components/administrator/ai/index.vue'
import pages from '../../components/administrator/pages/index.vue'
import menus from '../../components/administrator/menus/index.vue'
import medias from '../../components/administrator/medias/index.vue'
import fonts from '../../components/administrator/fonts/index.vue'
import sso_providers from '../../components/administrator/sso_providers/index.vue'
import extensions from '../../components/administrator/extensions/index.vue'
import ty_catalog from '../../components/administrator/ty_catalog/index.vue'
import automation from '../../components/administrator/automation/index.vue'
import forms from '../../components/administrator/forms/index.vue'
import dataviz from '../../components/administrator/dataviz/index.vue'
import service_accounts from '../../components/administrator/service_accounts/index.vue'
import journal from '../../components/administrator/journal/index.vue'
import system_updates from '../../components/administrator/system_updates/index.vue'
import redirects from '../../components/administrator/redirects/index.vue'
import { getAdminSidebarSections } from '../../application/adminSidebarRegistry.js'
import { getAdminPage, getAdminPageSections } from '../../application/adminPageRegistry.js'
import { ADMIN_PAGE_PATHS, adminPagePath } from '../../application/adminPagePaths.js'

const SIDEBAR_STORAGE_KEY = 'tycms.admin.sidebar.sections.v1'
const SIDEBAR_RAIL_STORAGE_KEY = 'tycms.admin.sidebar.rail.v1'

/** Lire les préférences d'ouverture sans faire échouer le shell si le stockage est indisponible.
 * Un seul groupe peut rester ouvert : un ancien état qui en contient plusieurs est ramené
 * au premier, les autres étant explicitement refermés. */
function readStoredSections() {
    try {
        const stored = JSON.parse(window.localStorage.getItem(SIDEBAR_STORAGE_KEY) ?? '{}')
        if (stored === null || typeof stored !== 'object' || Array.isArray(stored)) return {}

        const sections = {}
        let keptOpen = false
        for (const [id, open] of Object.entries(stored)) {
            sections[id] = open === true && !keptOpen
            if (sections[id]) keptOpen = true
        }

        return sections
    } catch {
        return {}
    }
}

/** Lire la préférence de panneau réduit, avec la même tolérance de stockage. */
function readStoredRail() {
    try {
        return window.localStorage.getItem(SIDEBAR_RAIL_STORAGE_KEY) === '1'
    } catch {
        return false
    }
}

export default {

	components: { dashboard, journal, fonts, info_system, users, user_assignments, user_groups, roles, spaces, languages, email_templates, sso_providers, admin_ai, pages, menus, medias, extensions, ty_catalog, automation, forms, dataviz, service_accounts, system_updates, redirects },

	props: {
		id: { type: [String, Number], default: null },
		canEditExtensions: { type: Boolean, default: false },
	},

	data() {

		return {
			editorOpen: false,
			// Sur petit écran, le panneau démarre replié sur sa ligne de titre.
			menuOpen: false,
			// Sur grand écran, le panneau peut se réduire en colonne d'icônes.
			menuRail: readStoredRail(),
			desktopLayout: window.matchMedia('(min-width: 768px)').matches,
			railMedia: null,
			openSections: readStoredSections(),
		}
	},

	computed: {
		page() {
			const page = this.$route.meta?.page
				?? (this.$route.name === 'admin-page' ? this.$route.params.page : '')
			return this.availablePages.includes(page) ? page : ''
		},
		adminPageId() {
			const id = this.$route.meta?.adminPageId
			return typeof id === 'string' ? id : null
		},
		adminPage() {
			return this.adminPageId ? getAdminPage(this.adminPageId) : null
		},
		currentPage() {
			if (this.adminPage) {
				return {
					label: this.adminPage.label,
					section: this.adminPage.section.label,
				}
			}

			if (this.page === 'dashboard') {
				return { label: 'Tableau de bord', section: 'Vue d’ensemble' }
			}

			for (const menu of this.allMenus) {
				const item = menu.items.find(candidate => candidate.page === this.page)
				if (item) return { label: item.label, section: menu.title }
			}

			return { label: 'Administration', section: 'Gestion du site et de ses espaces' }
		},
		currentTitle() {
			return this.currentPage.label
		},
		currentSectionTitle() {
			return this.currentPage.section
		},
		editorMode() {
			return this.editorOpen && this.page === 'pages'
		},
		railMode() {
			// Le rail n'a de sens qu'au-delà du palier mobile défini par le thème.
			return this.menuRail && this.desktopLayout
		},
		spaceTitle() {
			return this.conf.getSpace()?.title ?? ''
		},
		menus() {
			return [
				{
					id: 'system',
					title: 'Système',
					order: 10,
					defaultOpen: true,
					items: [
						{ page: 'system_information', label: 'Informations', icon: 'fa-solid fa-circle-info', permission: 'ROOT' },
						{ page: 'system_updates', label: 'Mises à jour', icon: 'fa-solid fa-arrows-rotate', permission: 'ROOT' },
						{ page: 'system_extensions', label: 'Extensions', icon: 'fa-solid fa-plug', permission: 'ROOT' },
						{ page: 'system_works', label: 'Travaux', icon: 'fa-solid fa-screwdriver-wrench', permission: 'ROOT' },
						{ page: 'system_redirects', label: 'Redirections', icon: 'fa-solid fa-arrow-right-arrow-left', permission: 'REDIRECT_MANAGE' },
						{ page: 'journal', label: 'Journaux', icon: 'fa-solid fa-clipboard-list', permission: 'SYS_EVENT_READ' },
						{ page: 'ty_catalog', label: 'Catalogues TyCMS', icon: 'fa-solid fa-book-open', permission: 'plg_ty_catalog__VIEW' },
					],
				},
				{
					id: 'administration',
					title: 'Administration',
					order: 20,
					defaultOpen: true,
					items: [
						{ page: 'admin_extensions', label: 'Configurations', icon: 'fa-solid fa-plug', permission: 'ROOT' },
						{ page: 'spaces', label: 'Espaces', icon: 'fa-solid fa-building', permission: 'SPACE_EDIT' },
						{ page: 'languages', label: 'Traductions', icon: 'fa-solid fa-language', permission: 'LANG_OVERRIDE_CRUD' },
						{ page: 'email_templates', label: 'Modèles d’e-mails', icon: 'fa-solid fa-envelope-open-text', permission: 'EMAIL_TEMPLATE_EDIT' },
						{ page: 'ai', label: 'Assistance IA', icon: 'fa-solid fa-wand-magic-sparkles', permission: 'SPACE_ADMIN' },
						{ page: 'sso_providers', label: 'SSO', icon: 'fa-solid fa-right-to-bracket', permission: 'SSO_CRUD' },
						{ page: 'fonts', label: 'Polices', icon: 'fa-solid fa-font', permission: 'FONT_ADD' },
					],
				},
				{
					id: 'content',
					title: 'Contenu',
					order: 30,
					defaultOpen: true,
					items: [
						{ page: 'menus', label: 'Menus', icon: 'fa-solid fa-bars', permission: 'MENU_READ' },
						{ page: 'pages', label: 'Pages', icon: 'fa-solid fa-file-lines', permission: 'PAGE_READ' },
						{ page: 'medias', label: 'Médias', icon: 'fa-solid fa-images', permission: 'MEDIA_READ' },
						{ page: 'forms', label: 'Formulaires', icon: 'fa-solid fa-clipboard-question', permission: 'plg_form__VIEW' },
						{ page: 'automation', label: 'Automatisations', icon: 'fa-solid fa-diagram-project', permission: 'plg_automation__VIEW' },
						{ page: 'dataviz', label: 'Dataviz', icon: 'fa-solid fa-chart-column', permission: 'plg_dataviz__VIEW' },
					],
				},
				{
					id: 'users',
					title: 'Utilisateurs et ACLs',
					order: 40,
					defaultOpen: true,
					items: [
						{ page: 'roles', label: 'Rôles', icon: 'fa-solid fa-user-shield', permission: 'ROLE_READ' },
						{ page: 'users', label: 'Utilisateurs', icon: 'fa-solid fa-users', permission: 'USERS_READ' },
						{ page: 'user_assignments', label: 'Attributions utilisateurs', icon: 'fa-solid fa-table-cells', permission: 'USERS_READ' },
						{ page: 'user_groups', label: 'Groupes utilisateurs', icon: 'fa-solid fa-user-group', permission: 'USER_GROUPS_READ' },
						{ page: 'service_accounts', label: 'Comptes de service', icon: 'fa-solid fa-robot', permission: 'ROOT' },
					],
				},
			]
				.map(menu => ({ ...menu, items: menu.items.filter(item => this.hasCorePageAccess(item)) }))
				.filter(menu => menu.items.length)
		},
		extensionMenus() {
			// Les sections de liens restent valides pour une extension qui ne
			// fournit pas de composant. Les pages d'extension remplacent une
			// section de même identifiant : elles sont montées dans le shell.
			const sectionsById = new Map()

			for (const section of getAdminSidebarSections()) {
				if (!this.hasSidebarAccess(section)) continue
				const items = section.items.filter(item => this.hasSidebarAccess(item))
				if (items.length) sectionsById.set(section.id, {
					id: section.id,
					title: section.label,
					order: section.order,
					defaultOpen: section.defaultOpen,
					items,
				})
			}

			for (const section of getAdminPageSections()) {
				if (!this.hasSidebarAccess(section)) continue
				const items = section.items
					.filter(page => this.hasSidebarAccess(page))
					.map(page => ({
						id: page.id,
						pageId: page.id,
						label: page.label,
						icon: page.icon,
						permission: page.permission,
						extension: page.extension,
						routeName: page.routeName,
					}))
				if (items.length) sectionsById.set(section.id, {
					id: section.id,
					title: section.label,
					order: section.order,
					defaultOpen: section.defaultOpen,
					items,
				})
			}

			return [...sectionsById.values()]
		},
		allMenus() {
			return [...this.menus, ...this.extensionMenus].sort((left, right) =>
				(left.order ?? 100) - (right.order ?? 100) || left.id.localeCompare(right.id))
		},
		availablePages() { return ['dashboard', ...this.menus.flatMap(menu => menu.items.map(item => item.page))] },
		dashboardGroups() {
			return this.allMenus
				.map(menu => ({
					...menu,
					items: menu.items
						.filter(item => item.page !== 'dashboard')
						.map(item => item.page ? { ...item, path: adminPagePath(item.page) } : item),
				}))
				.filter(menu => menu.items.length)
		},
		hasFontPermission() {
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return this.acl.hasGlobalPermission('FONT_MANAGE', 1)
				|| Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('FONT_ADD', Number(id)))
		},
		hasRoleDirectoryPermission() {
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('ROLE_READ', Number(id))
				|| this.acl.hasGlobalPermission('ROLE_CRUD', Number(id)))
		},
		hasUserDirectoryPermission() {
			const permissions = ['USERS_READ', 'USERS_CRUD', 'USERS_ADMIN', 'USER_ROLES_READ', 'USER_ROLES_CRUD', 'USER_GROUPS_ASSIGN']
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return Object.keys(parentIds).some(id => permissions.some(permission =>
				this.acl.hasGlobalPermission(permission, Number(id))))
		},
		hasUserAssignmentsPermission() {
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('USERS_READ', Number(id)))
		},
		hasGroupDirectoryPermission() {
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('USER_GROUPS_READ', Number(id))
				|| this.acl.hasGlobalPermission('USER_GROUPS_CRUD', Number(id)))
		},
		hasLanguagePermission() {
			// Le droit peut être accordé sur un Space enfant sans exister à la racine.
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}

			return Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('LANG_OVERRIDE_CRUD', Number(id)))
		},
		hasEmailTemplatePermission() {
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('EMAIL_TEMPLATE_EDIT', Number(id)))
		},
		hasAiAdminPermission() {
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('SPACE_ADMIN', Number(id)))
		},
		hasJournalPermission() {
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('SYS_EVENT_READ', Number(id)))
		},
		hasTyCatalogPermission() {
			// Le serveur de catalogues peut être désactivé par configuration locale.
			return this.conf.getExtensions().includes('plg_ty_catalog')
				&& this.acl.hasGlobalPermission('plg_ty_catalog__VIEW')
		},
		hasSsoPermission() {
			const parentIds = this.conf.getAcl()?.space_parent_ids ?? {}
			return Object.keys(parentIds).some(id => this.acl.hasGlobalPermission('SSO_CRUD', Number(id)))
		},
		hasAutomationPermission() {
			// Une extension désactivée ne reçoit ni contrôleur ni route.
			return this.conf.getExtensions().includes('plg_automation')
				&& this.acl.hasGlobalPermission('plg_automation__VIEW')
		},
		hasFormPermission() {
			// Une extension désactivée ne reçoit ni contrôleur ni route.
			return this.conf.getExtensions().includes('plg_form')
				&& this.acl.hasGlobalPermission('plg_form__VIEW')
		},
		hasDataVizPermission() {
			// Une extension désactivée ne reçoit ni contrôleur ni route.
			return this.conf.getExtensions().includes('plg_dataviz')
				&& this.acl.hasGlobalPermission('plg_dataviz__VIEW')
		},
	},
	watch: {
		availablePages() { this.ensureAvailableRoute() },
		page() {
			this.ensureActiveSectionOpen()
			this.collapseMenu()
		},
		adminPageId() {
			this.ensureActiveSectionOpen()
			this.collapseMenu()
		},
		allMenus() { this.ensureActiveSectionOpen() },
	},

	created() {
		// Les retours du navigateur passent par les mêmes confirmations que le menu.
		this.removeAdminGuard = this.$router.beforeEach(async (to, from) => {
			const target = to.meta?.page ?? (to.name === 'admin-page' ? to.params.page : '')
			const fromPage = from.meta?.page ?? (from.name === 'admin-page' ? from.params.page : '')

			// Les anciennes pages Système et Extensions sont remplacées par les
			// nouvelles pages ; conserver les liens et les query de onglet.
			if (target === 'info_system') {
				return { path: ADMIN_PAGE_PATHS.system_information, query: to.query, replace: true }
			}
			if (target === 'extensions') {
				const tab = to.query?.tab
				const systemPage = ['management', 'updates', 'installation'].includes(tab)
				return {
					path: ADMIN_PAGE_PATHS[systemPage ? 'system_extensions' : 'admin_extensions'],
					query: to.query,
					replace: true,
				}
			}

			if (to.name === 'admin-page' && ADMIN_PAGE_PATHS[target]) {
				return { path: ADMIN_PAGE_PATHS[target], query: to.query, replace: true }
			}

			if (to.meta?.adminPageId) {
				const page = getAdminPage(to.meta.adminPageId)
				if (page && this.hasSidebarAccess(page) && this.hasSidebarAccess(page.section)) return true

				const fallback = this.defaultPage()
				if (fallback) return { path: adminPagePath(fallback), replace: true }
				return { path: '/dashboard', replace: true }
			}

			if (!this.availablePages.includes(target)) {
				const fallback = this.defaultPage()
				if (fallback) return { path: adminPagePath(fallback), replace: true }
				if (to.name !== 'admin-page' || target) return { path: '/dashboard', replace: true }
			}

			if (fromPage === target) return true
			if (fromPage === 'ai' && this.$refs.aiPage && !await this.$refs.aiPage.canLeave()) return false
			if (fromPage === 'email_templates' && this.$refs.emailTemplatesPage && !await this.$refs.emailTemplatesPage.canLeave()) return false
			if (fromPage === 'pages' && this.$refs.pagesPage && !await this.$refs.pagesPage.canLeave()) return false
			return true
		})

		this.removeAdminAfterEach = this.$router.afterEach((to, from, failure) => {
			if (failure) return
			// Ne fermer le document qu'après une navigation effectivement acceptée.
			const fromPage = from.meta?.page ?? (from.name === 'admin-page' ? from.params.page : '')
			const toPage = to.meta?.page ?? (to.name === 'admin-page' ? to.params.page : '')
			if (fromPage === 'pages' && toPage !== 'pages') this.stores.useAdminPagesStore().close()
		})
	},

	async mounted() {
		// Suivre le palier mobile : le rail ne doit pas rester actif en colonne.
		this.railMedia = window.matchMedia('(min-width: 768px)')
		this.desktopLayout = this.railMedia.matches
		this.railMedia.addEventListener('change', this.onRailMediaChange)
		await this.$router.isReady()
		this.ensureAvailableRoute()
		this.ensureActiveSectionOpen()
	},

	beforeUnmount() {
		this.railMedia?.removeEventListener('change', this.onRailMediaChange)
		this.removeAdminGuard?.()
		this.removeAdminAfterEach?.()
	},

	methods: {
		toggleMenu() {
			this.menuOpen = !this.menuOpen
		},
		toggleRail() {
			this.menuRail = !this.menuRail
			try {
				window.localStorage.setItem(SIDEBAR_RAIL_STORAGE_KEY, this.menuRail ? '1' : '0')
			} catch {
				// Le stockage peut être indisponible ; l'état reste valable en mémoire.
			}
		},
		onRailMediaChange(event) {
			this.desktopLayout = event.matches
		},
		collapseMenu() {
			this.menuOpen = false
		},
		closeMenuOnNavigation(event) {
			// Seul le choix d'une page replie le panneau ; les titres de section
			// gardent leur état d'ouverture.
			if (event.target?.closest?.('a.menu-item')) this.collapseMenu()
		},
		menuTarget(item) {
			// Dataviz ouvre toujours son onglet d'entrée, jamais le dernier sous-onglet.
			if (item.page === 'dataviz') return { name: 'admin-dataviz-dashboards' }

			const path = adminPagePath(item.page)
			return path ? { path } : { name: 'admin-page', params: { page: item.page } }
		},
		defaultPage() {
			return this.availablePages[0] ?? ''
		},
		ensureAvailableRoute() {
			if (this.adminPageId) return
			if (this.page || (this.$route.name === 'admin-page' && !this.$route.params.page && !this.availablePages.length)) return
			const page = this.defaultPage()
			this.$router.replace(page ? { path: adminPagePath(page) } : { path: '/dashboard' })
		},
		hasCorePageAccess(item) {
			// Les pages Core gardent leurs règles historiques ; la liste latérale
			// n'est qu'un filtre d'affichage, les contrôleurs et WF revérifient.
			switch (item.page) {
				case 'system_information':
				case 'system_updates':
				case 'system_works':
					return this.acl.isRoot()
				case 'system_extensions':
				case 'admin_extensions':
					return this.canEditExtensions || this.acl.isRoot()
				case 'system_redirects':
					return this.acl.isRoot() || this.acl.hasGlobalPermission('REDIRECT_MANAGE')
				case 'journal':
					return this.hasJournalPermission
				case 'ty_catalog':
					return this.hasTyCatalogPermission
				case 'spaces':
					return this.acl.hasGlobalPermission('SPACE_EDIT') || this.acl.hasGlobalPermission('SPACE_ADMIN')
				case 'languages':
					return this.hasLanguagePermission
				case 'email_templates':
					return this.hasEmailTemplatePermission
				case 'ai':
					return this.hasAiAdminPermission
				case 'fonts':
					return this.hasFontPermission
				case 'sso_providers':
					return this.hasSsoPermission
				case 'medias':
					return this.acl.hasGlobalPermission('MEDIA_READ') || this.acl.hasGlobalPermission('MEDIA_CRUD')
				case 'forms':
					return this.hasFormPermission
				case 'automation':
					return this.hasAutomationPermission
				case 'dataviz':
					return this.hasDataVizPermission
				case 'roles':
					return this.acl.hasGlobalPermission('ROLE_READ') || this.hasRoleDirectoryPermission
				case 'users':
					return this.acl.hasGlobalPermission('USERS_READ') || this.hasUserDirectoryPermission
				case 'user_assignments':
					return this.acl.hasGlobalPermission('USERS_READ') || this.hasUserAssignmentsPermission
				case 'user_groups':
					return this.acl.hasGlobalPermission('USER_GROUPS_READ') || this.hasGroupDirectoryPermission
				case 'service_accounts':
					return this.acl.isRoot()
				default:
					return item.permission ? this.acl.hasGlobalPermission(item.permission) : true
			}
		},
		hasSidebarAccess(entry) {
			// L'affichage suit l'ACL et les extensions chargées ; la route cible
			// refait toujours son propre contrôle serveur.
			if (entry.extension && !this.conf.getExtensions().includes(entry.extension)) return false
			if (entry.permission && !this.acl.hasGlobalPermission(entry.permission)) return false

			return true
		},
		isSectionOpen(section) {
			// L'état enregistré fait foi : l'absence d'entrée signifie que le groupe est replié.
			return this.openSections[section.id] === true
		},
		toggleSection(section) {
			// Accordéon : ouvrir un groupe referme le précédent ; le refermer ne laisse
			// aucun groupe ouvert. La valeur false distingue un repli volontaire d'un état
			// jamais enregistré, afin de ne pas rouvrir un groupe par défaut au rechargement.
			this.openSections = { [section.id]: !this.isSectionOpen(section) }
			this.persistOpenSections()
		},
		persistOpenSections() {
			try {
				window.localStorage.setItem(SIDEBAR_STORAGE_KEY, JSON.stringify(this.openSections))
			} catch {
				// Le stockage peut être indisponible ; l'état reste valable en mémoire.
			}
		},
		ensureActiveSectionOpen() {
			const active = this.activeSection()

			// Le groupe de la page active devient le seul groupe ouvert.
			if (active) {
				if (this.isSectionOpen(active)) return

				this.openSections = { [active.id]: true }
				this.persistOpenSections()
				return
			}

			// Sur le tableau de bord, sans préférence encore enregistrée, ouvrir le
			// premier groupe déclaré ouvert par défaut.
			if (Object.keys(this.openSections).length) return

			const fallback = this.allMenus.find(menu => menu.defaultOpen !== false)
			if (!fallback) return

			this.openSections = { [fallback.id]: true }
			this.persistOpenSections()
		},
		activeSection() {
			return this.allMenus.find(menu => menu.items.some(item =>
				item.pageId ? item.pageId === this.adminPageId : item.page === this.page))
		},
	},

}
</script>
