<template>
	<section class="page-editor" :class="{ 'page-editor--workspace': current }">
		<p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
		<PageWorkspace v-if="current" @close="close" @save="save" />
		<template v-else>
			<div class="d-flex justify-content-between align-items-center mb-3">
				<button type="button" class="btn btn-primary btn-sm" :disabled="!editableSpaces.length" @click="openCreate">+ Nouvelle page</button>
			</div>
			<div v-if="!store.loading && store.spaces.length" class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Filtrer les pages par Space">
				<button type="button" class="badge p-2 rounded-pill border-0" :class="selectedSpaceId === null ? 'text-bg-primary' : 'text-bg-secondary'"
					:aria-pressed="selectedSpaceId === null" @click="selectedSpaceId = null">Tous les Spaces</button>
				<button v-for="space in store.spaces" :key="space.id" type="button" class="badge rounded-pill border-0"
					:class="selectedSpaceId === space.id ? 'text-bg-primary' : 'text-bg-secondary'"
					:aria-pressed="selectedSpaceId === space.id" @click="selectedSpaceId = space.id">{{ space.title }}</button>
			</div>
			<!-- Garder les filtres de statut directement accessibles au-dessus de la liste. -->
			<div v-if="!store.loading" class="d-flex flex-wrap align-items-center gap-3 mb-3" role="group" aria-label="Filtrer par statut">
				<div class="form-check form-switch mb-0">
					<input id="pages-filter-archived" v-model="showArchived" class="form-check-input" type="checkbox">
					<label class="form-check-label" for="pages-filter-archived">Afficher les archivées</label>
				</div>
				<div class="form-check form-switch mb-0">
					<input id="pages-filter-trashed" v-model="showTrashed" class="form-check-input" type="checkbox">
					<label class="form-check-label" for="pages-filter-trashed">Afficher la corbeille</label>
				</div>
			</div>
			<div v-if="store.loading" class="text-muted">Chargement des pages…</div>
			<data-table v-else class="pages-data-table" :fields="fields" :items="filteredPages" :pagination-enabled="true"
				:row-hover="true" :clickable-row="true" :auto-scroll-enabled="true" default-sort-key="name" @click:row="page => open(page.id)">
				<template #cell_status="{ item }"><item_status :status="item.status" /></template>
				<template #cell_actions="{ item }">
					<button type="button" class="btn btn-outline-primary btn-sm" :title="item.canEdit ? 'Modifier' : 'Voir'"
						:aria-label="`${item.canEdit ? 'Modifier' : 'Voir'} ${item.name}`" @click.stop="open(item.id)">
						<i :class="item.canEdit ? 'fa-solid fa-pen-to-square' : 'fa-solid fa-eye'" aria-hidden="true"></i>
					</button>
					<div v-if="item.canEdit" class="btn-group btn-group-sm ms-1" @click.stop>
						<button type="button" class="btn btn-outline-secondary dropdown-toggle" title="Changer le statut"
							:disabled="processingPageId !== null" data-bs-toggle="dropdown" aria-expanded="false">
							<i class="fa-solid fa-pen" aria-hidden="true"></i><span class="visually-hidden">Changer le statut</span>
						</button>
						<ul class="dropdown-menu dropdown-menu-end">
							<li v-for="status in statuses" :key="status"><button type="button" class="dropdown-item"
								:disabled="processingPageId !== null || item.status === status" @click="changeStatus(item, status)"><item_status :status="status" /></button></li>
						</ul>
					</div>
					<span v-if="item.canEdit && item.status === -2" class="ms-2" @click.stop>
						<delete_btn text_class="text-danger" :confirm_text="`Supprimer définitivement « ${item.name} » ?`" @click="deletePage(item)" />
					</span>
				</template>
			</data-table>
		</template>

		<modal v-if="createVisible" :visible="true" width="520px" :closable="!creating" @close="closeCreate">
			<template #header>Nouvelle page</template>
			<template #body>
				<form id="page-create-form" @submit.prevent="createPage">
					<div v-if="createError" class="alert alert-warning" role="alert">{{ createError }}</div>
					<div class="mb-3">
						<label for="page-create-name" class="form-label">Nom</label>
						<input id="page-create-name" v-model.trim="createForm.name" class="form-control"
							maxlength="100" required :disabled="creating">
					</div>
					<div class="mb-3">
						<label for="page-create-space" class="form-label">Space</label>
						<select id="page-create-space" v-model.number="createForm.space_id" class="form-select" :disabled="creating">
							<option v-for="space in editableSpaces" :key="space.id" :value="space.id">{{ space.title }}</option>
						</select>
					</div>
					<div class="mb-3">
						<label for="page-create-type" class="form-label">Type</label>
						<select id="page-create-type" v-model.number="createForm.type" class="form-select" :disabled="creating">
							<option :value="2">Éditeur visuel</option>
							<option v-if="acl.isRoot()" :value="1">HTML brut</option>
						</select>
					</div>
					<p class="small text-muted mb-0">La page est créée immédiatement puis ouverte dans l’éditeur.</p>
				</form>
			</template>
			<template #footer>
				<button type="button" class="btn btn-outline-secondary me-2 esc" :disabled="creating" @click="closeCreate">Annuler</button>
				<button type="submit" form="page-create-form" class="btn btn-primary" :disabled="creating">
					{{ creating ? 'Création…' : 'Créer et modifier' }}
				</button>
			</template>
		</modal>
	</section>
</template>

<script>
import PageWorkspace from './PageWorkspace.vue'

export default {
	components: { PageWorkspace },
	emits: ['workspace-change'],
	data: () => ({
		error: '', selectedSpaceId: null, showArchived: false, showTrashed: false, processingPageId: null,
		createVisible: false, creating: false, createError: '',
		createForm: { name: '', space_id: null, type: 2 },
		statuses: [1, 0, -1, -2],
		fields: [
			{ key: 'id', label: 'Id', sortable: true, filter: 'search' },
			{ key: 'name', label: 'Nom', sortable: true, filter: 'search' },
			{ key: 'space_title', label: 'Space', sortable: true, filter: 'search' },
			{ key: 'status', label: 'Statut', sortable: true },
			{ key: 'actions', label: 'Actions', class: 'text-end' },
		],
	}),
	computed: {
		store() { return this.stores.useAdminPagesStore() },
		current() { return this.store.current },
		filteredPages() {
			// Fournir le nom du Space au tableau pour son tri et sa recherche.
			return this.store.pages
				.filter(page => (this.selectedSpaceId === null || page.space_id === this.selectedSpaceId)
					&& (page.status === 1 || page.status === 0 || (page.status === -1 && this.showArchived) || (page.status === -2 && this.showTrashed)))
				.map(page => ({ ...page, space_title: this.spaceName(page.space_id) }))
		},
		editableSpaces() { return this.store.spaces.filter(space => space.canEdit) },
		routePageId() {
			if (this.$route.name !== 'admin-page-edit') return null
			const id = Number(this.$route.params.pageId)
			return Number.isInteger(id) && id > 0 ? id : null
		},
	},
	watch: {
		current(value) { this.$emit('workspace-change', Boolean(value)) },
		routePageId() { this.syncRoute() },
	},
	created() {
		// Couvre les changements d'URL internes à la page Pages (éditeur A, éditeur B,
		// retour à la liste) ; le shell garde le contrôle en quittant le groupe.
		this.removeEditorGuard = this.$router.beforeEach(async (to, from) => {
			if (this.routePageOf(from) !== 'pages' || this.routePageOf(to) !== 'pages') return true
			const fromId = from.name === 'admin-page-edit' ? Number(from.params.pageId) : null
			const toId = to.name === 'admin-page-edit' ? Number(to.params.pageId) : null
			if (fromId === toId) return true
			if (!this.store.current || !this.store.isDirty) return true
			return await this.askYesNoAsync('Quitter cette page sans enregistrer les modifications ?')
		})
	},
	async mounted() {
		this.$emit('workspace-change', Boolean(this.current))
		try { await this.store.loadDirectory() } catch (error) { this.error = error.message }
		await this.syncRoute()
	},
	beforeUnmount() {
		this.removeEditorGuard?.()
		this.$emit('workspace-change', false)
	},
	methods: {
		spaceName(spaceId) { return this.store.spaces.find(space => space.id === spaceId)?.title ?? `Espace #${spaceId}` },
		routePageOf(route) {
			return route.meta?.page ?? (route.name === 'admin-page' ? route.params.page : '')
		},
		async syncRoute() {
			const id = this.routePageId
			if (id === null) {
				if (this.store.current) this.store.close()
				return
			}
			if (this.store.current?.id === id) return
			this.error = ''
			try { await this.store.open(id) } catch (error) { this.error = error.message }
		},
		async open(id) {
			this.error = ''
			await this.$router.push({ name: 'admin-page-edit', params: { pageId: id } })
		},
		openCreate() {
			this.createError = ''
			this.creating = false
			this.createForm = { name: '', space_id: this.editableSpaces[0]?.id ?? null, type: 2 }
			this.createVisible = true
		},
		closeCreate() {
			if (this.creating) return
			this.createVisible = false
			this.createError = ''
		},
		async createPage() {
			if (this.creating) return
			const name = this.createForm.name.trim()
			const spaceId = Number(this.createForm.space_id)
			if (name === '') { this.createError = 'Le nom de la page est requis.'; return }
			if (!Number.isInteger(spaceId) || spaceId < 1) { this.createError = 'Choisissez un Space.'; return }
			this.creating = true
			this.createError = ''
			try {
				const page = await this.store.createPage({ name, spaceId, type: Number(this.createForm.type) })
				this.createVisible = false
				await this.$router.push({ name: 'admin-page-edit', params: { pageId: page.id } })
			} catch (error) {
				this.createError = error.message
			} finally {
				this.creating = false
			}
		},
		async processPage(page, action) {
			if (this.processingPageId !== null) return
			this.processingPageId = page.id
			this.error = ''
			try { await action() } catch (error) { this.error = error.message }
			finally { this.processingPageId = null }
		},
		async changeStatus(page, status) { await this.processPage(page, () => this.store.changeStatus(page.id, status)) },
		async deletePage(page) {
			if (this.processingPageId !== null || !await this.askYesNoAsync(`Supprimer définitivement « ${page.name} » ?`)) return
			await this.processPage(page, () => this.store.deletePage(page.id))
		},
		async canLeave() {
			return !this.store.current || !this.store.isDirty || await this.askYesNoAsync('Quitter cette page sans enregistrer les modifications ?')
		},
		async close() {
			if (!await this.canLeave()) return
			this.store.close()
			this.error = ''
			if (this.routePageId !== null) await this.$router.push({ path: '/content/pages' })
		},
		async save() {
			this.error = ''
			this.showModaleWait()
			let saved = false
			try { saved = await this.store.save() }
			catch (error) { this.error = error.message }
			finally { this.hideModaleWait() }
			if (saved) this.showModaleSuccess('Page enregistrée')
		},
	},
}
</script>

<style scoped>
.pages-data-table { width: fit-content; max-width: 100%; }
.pages-data-table :deep(table) { width: auto; }
</style>
