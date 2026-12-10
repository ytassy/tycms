<template>
	<div class="menu-page">
		<div v-if="loading" class="py-4 text-center"><spinner /></div>

		<div v-else-if="error" class="alert alert-warning" role="alert">
			<span>{{ error }}</span>
			<button type="button" class="btn btn-outline-secondary btn-sm ms-2" @click="loadMenus">Réessayer</button>
		</div>

		<!-- Liste des menus -->
		<section v-else-if="isMenuList">
			<div class="d-flex justify-content-end mb-2">
				<button type="button" class="btn btn-primary btn-sm" @click="openMenuCreate">
					<i class="fa-solid fa-plus" aria-hidden="true"></i> Ajouter un menu
				</button>
			</div>
			<data-table
				:fields="menuFields"
				:items="menus"
				:pagination-enabled="true"
				:clickable-row="true"
				:row-hover="true"
				:auto-scroll-enabled="true"
				default-sort-key="name"
				@click:row="openMenu"
			>
				<template #cell_actions="{ item }">
					<button
						type="button"
						class="btn btn-outline-secondary btn-sm me-1"
						title="Voir les éléments du menu"
						:aria-label="`Voir les éléments du menu ${item.name}`"
						@click.stop="openMenu(item)"
					>
						<i class="fa-solid fa-list" aria-hidden="true"></i>
					</button>
					<button
						type="button"
						class="btn btn-outline-primary btn-sm"
						title="Modifier"
						:disabled="!item.user_defined"
						@click.stop="openMenuEdit(item)"
					>
						<i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span class="visually-hidden">Modifier</span>
					</button>
					<button
						v-if="item.user_defined"
						type="button"
						class="btn btn-outline-danger btn-sm ms-1"
						:title="item.itemsCount > 0 ? 'Un menu doit être vide pour être supprimé' : 'Supprimer'"
						:aria-label="`Supprimer le menu ${item.name}`"
						:disabled="deletingMenuId !== null || item.itemsCount > 0"
						@click.stop="deleteMenu(item)"
					>
						<spinner v-if="deletingMenuId === item.id" size="sm" />
						<i v-else class="fa-solid fa-trash" aria-hidden="true"></i>
					</button>
				</template>
			</data-table>
		</section>

		<!-- Édition d'un menu, en pleine page -->
		<MenuEditor
			v-else-if="isMenuEditor"
			ref="menuEditor"
			:key="routeMenuId ?? 'new'"
			:menu-id="routeMenuId"
			:saving="savingMenu"
			@close="backToMenuList"
			@save="saveMenu"
		/>

		<!-- Édition d'un élément, en pleine page -->
		<MenuItemEditor
			v-else-if="isMenuItemEditor"
			ref="menuItemEditor"
			:key="`${routeMenuId}:${routeItemId ?? 'new'}`"
			:menu-id="routeMenuId"
			:item-id="routeItemId"
			:saving="savingItem"
			@close="backToMenuItems"
			@save="saveItem"
		/>

		<!-- Éléments du menu sélectionné -->
		<section v-else-if="isMenuItems && selectedMenu">
			<div class="d-flex justify-content-between align-items-center mb-3">
				<div class="d-flex align-items-center gap-3">
					<button type="button" class="btn btn-outline-secondary btn-sm" @click="backToMenuList">
						<i class="fa-solid fa-arrow-left-long" aria-hidden="true"></i> Retour
					</button>
					<h2 class="h4 mb-0">{{ selectedMenu.name }}</h2>
				</div>
				<div class="d-flex gap-2">
					<button type="button" class="btn btn-outline-primary btn-sm" :disabled="!selectedMenu.user_defined"
						@click="openMenuEdit(selectedMenu)">
						<i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Modifier le menu
					</button>
					<button v-if="selectedMenu.user_defined" type="button" class="btn btn-outline-danger btn-sm"
						:title="selectedMenu.itemsCount > 0 ? 'Un menu doit être vide pour être supprimé' : 'Supprimer'"
						:disabled="deletingMenuId !== null || selectedMenu.itemsCount > 0"
						@click="deleteMenu(selectedMenu)">
						<spinner v-if="deletingMenuId === selectedMenu.id" size="sm" />
						<i v-else class="fa-solid fa-trash" aria-hidden="true"></i> Supprimer
					</button>
				</div>
			</div>

			<comp_menu
				:menu="selectedMenu"
				@create-item="openMenuItemCreate"
				@edit-item="openMenuItemEdit"
			/>
		</section>

		<!-- Menu absent de la liste chargée : supprimé, hors droit ou URL manuelle. -->
		<section v-else class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
			<span>Ce menu est introuvable ou vous n’avez pas le droit de le consulter.</span>
			<button type="button" class="btn btn-outline-secondary btn-sm" @click="backToMenuList">Retour à la liste</button>
		</section>
	</div>
</template>

<script>

import comp_menu from './menu.vue'
import MenuEditor from './editor.vue'
import MenuItemEditor from './item_editor.vue'

// Routes qui affichent un formulaire et peuvent donc avoir une saisie à confirmer.
const EDITOR_ROUTES = ['admin-menu-new', 'admin-menu-edit', 'admin-menu-item-new', 'admin-menu-item-edit']

export default {

	components: { comp_menu, MenuEditor, MenuItemEditor },

	data() {
		return {
			menuFields: [
				{ key: 'name', label: 'Nom', sortable: true, filter: 'search' },
				{ key: 'space_title', label: 'Espace', sortable: true, filter: 'search' },
				{ key: 'alias', label: 'Alias', sortable: true, filter: 'search',
					formatter: (menu) => menu.alias || '/' },
				{ key: 'itemsCount', label: 'Éléments', sortable: true },
				{ key: 'actions', label: '', class: 'text-end' },
			],
			loading: true,
			error: '',
			savingMenu: false,
			savingItem: false,
			deletingMenuId: null,
			removeEditorGuard: null,
		}
	},

	computed: {
		adminMenusStore() {
			return this.stores.useAdminMenusStore()
		},

		menus() {
			return this.adminMenusStore.menuList
		},

		// La ressource affichée vient de l'URL : un rechargement de page reste cohérent.
		routeMenuId() {
			const menuId = Number(this.$route.params.menuId)
			return Number.isInteger(menuId) && menuId > 0 ? menuId : null
		},

		routeItemId() {
			const itemId = Number(this.$route.params.itemId)
			return Number.isInteger(itemId) && itemId > 0 ? itemId : null
		},

		isMenuList() {
			return this.$route.name === 'admin-menus'
		},

		isMenuEditor() {
			return this.$route.name === 'admin-menu-new' || this.$route.name === 'admin-menu-edit'
		},

		isMenuItemEditor() {
			return this.$route.name === 'admin-menu-item-new' || this.$route.name === 'admin-menu-item-edit'
		},

		isMenuItems() {
			return this.$route.name === 'admin-menu-items'
		},

		selectedMenu() {
			if (this.routeMenuId === null) return null

			return this.menus.find(menu => menu.id === this.routeMenuId) ?? null
		},
	},

	async mounted() {
		// Le shell ne rend pas de router-view : un garde de la page couvre ses éditeurs.
		// Sans lui, quitter un formulaire modifié perdrait la saisie sans confirmation.
		this.removeEditorGuard = this.$router.beforeEach(async (to, from) => {
			if (!EDITOR_ROUTES.includes(from.name)) return true

			const editor = this.$refs.menuEditor ?? this.$refs.menuItemEditor
			if (editor?.canLeave && !await editor.canLeave()) return false

			return true
		})

		await this.loadMenus()
	},

	beforeUnmount() {
		this.removeEditorGuard?.()
	},

	methods: {
		async loadMenus() {
			this.loading = this.adminMenusStore.menus === null
			this.error = ''

			try {
				await this.adminMenusStore.loadMenus()
			} catch (_) {
				this.error = 'Impossible de charger les menus.'
			} finally {
				this.loading = false
			}
		},

		openMenu(menu) {
			this.$router.push({ name: 'admin-menu-items', params: { menuId: menu.id } })
		},

		openMenuCreate() {
			this.$router.push({ name: 'admin-menu-new' })
		},

		openMenuEdit(menu) {
			if (!menu.user_defined) return

			this.$router.push({ name: 'admin-menu-edit', params: { menuId: menu.id } })
		},

		openMenuItemCreate() {
			this.$router.push({ name: 'admin-menu-item-new', params: { menuId: this.routeMenuId } })
		},

		openMenuItemEdit(item) {
			this.$router.push({
				name: 'admin-menu-item-edit',
				params: { menuId: this.routeMenuId, itemId: item.id },
			})
		},

		backToMenuList() {
			// La promesse permet d'attendre la navigation dans un enregistrement.
			return this.$router.push({ name: 'admin-menus' })
		},

		backToMenuItems() {
			if (this.routeMenuId === null) return this.backToMenuList()

			return this.$router.push({ name: 'admin-menu-items', params: { menuId: this.routeMenuId } })
		},

		async saveMenu(values) {
			if (this.savingMenu) return

			this.savingMenu = true
			try {
				if (this.$route.name === 'admin-menu-new') {
					const menuId = await this.adminMenusStore.createMenu(values)
					this.showModaleSuccess('Menu créé.')
					await this.afterMenuSaved(menuId)
					return
				}

				if (this.routeMenuId === null) return

				await this.adminMenusStore.updateMenu(this.routeMenuId, values)
				this.showModaleSuccess()

				// Garder `savingMenu` actif pendant les gardes de navigation : la
				// saisie vient d'être enregistrée, elle ne doit pas être confirmée.
				await this.backToMenuList()
			} finally {
				this.savingMenu = false
			}
		},

		afterMenuSaved(menuId) {
			// Ouvrir directement les entrées du menu qui vient d'être créé.
			if (menuId === null) return this.backToMenuList()

			return this.$router.push({ name: 'admin-menu-items', params: { menuId } })
		},

		async saveItem(values) {
			if (this.savingItem || this.routeMenuId === null) return

			this.savingItem = true
			try {
				if (this.routeItemId === null) {
					await this.adminMenusStore.createMenuItem(this.routeMenuId, values)
				} else {
					await this.adminMenusStore.updateMenuItem(this.routeItemId, values)
				}

				this.showModaleSuccess()

				// La navigation est attendue : le formulaire est déjà enregistré et
				// `savingItem` doit rester vrai pendant les gardes.
				await this.backToMenuItems()
			} finally {
				this.savingItem = false
			}
		},

		async deleteMenu(menu) {
			if (this.deletingMenuId !== null || !menu.user_defined || menu.itemsCount > 0) return
			if (!await this.askYesNoAsync(`Supprimer définitivement le menu vide « ${menu.name} » ?`)) return

			this.deletingMenuId = menu.id
			try {
				await this.adminMenusStore.deleteMenu(menu.id)
			} finally {
				this.deletingMenuId = null
			}

			// La ressource supprimée peut être celle affichée : revenir à la liste.
			if (this.$route.name === 'admin-menu-items' && this.selectedMenu === null) await this.backToMenuList()
		},
	},
}
</script>

<style scoped>
/* Conteneur de page : la barre d'outils et les tableaux restent groupés sur grand écran. */
.menu-page {
	max-width: 1100px;
}
</style>
