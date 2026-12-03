<template>
	<section>
		<form-editor v-if="isEditorRoute && store.current" ref="formEditor"
			@open-responses="openCurrentResponses" @close="backToForms" />
		<div v-else-if="isEditorRoute" class="py-3"><spinner /></div>
		<form-responses-view v-else-if="isResponsesRoute && routeFormId" ref="formResponsesView"
			:form-id="routeFormId" @close="backToForms" />

		<template v-else>
			<h1>Formulaires</h1>
			<p>
				Un formulaire est un contenu versionné : le brouillon se modifie, la version publiée est
				immuable et la publication migre les réponses vers la nouvelle version.
			</p>

			<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>

			<section v-if="canCreateSpaces.length" class="card mb-4">
				<div class="card-body">
					<h2 class="h4">Nouveau formulaire</h2>
					<div class="row g-2 align-items-end">
						<div class="col-sm-4">
							<label class="form-label" for="form-space">Space</label>
							<select id="form-space" v-model.number="spaceId" class="form-select">
								<option v-for="space in canCreateSpaces" :key="space.id" :value="space.id">{{ space.title }}</option>
							</select>
						</div>
						<div class="col-sm-6">
							<label class="form-label" for="form-title">Titre d’administration</label>
							<input id="form-title" v-model="title" class="form-control" maxlength="255"
								placeholder="Inscription à un atelier" @keyup.enter="create">
						</div>
						<div class="col-sm-2">
							<button type="button" class="btn btn-primary w-100" :disabled="creating || !title.trim() || !spaceId"
								@click="create">
								<span v-if="creating" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
								Créer
							</button>
						</div>
					</div>
				</div>
			</section>

			<div v-if="store.loading && !store.forms.length" class="py-3"><spinner /></div>

			<data-table v-else-if="store.forms.length" :fields="fields" :items="items" :pagination-enabled="true"
				:initial-per-page="20" :per-page-options="[10, 20, 50]" :row-hover="true"
				:filters-default-opened="true" :auto-scroll-enabled="true" default-sort-key="updated"
				table-class="align-middle">
				<template #cell_admin_title="{ item }">
					<button type="button" class="btn btn-link p-0 text-start" @click="open(item)">
						{{ item.admin_title }}
					</button>
				</template>
				<template #cell_state_label="{ item }">
					<span class="badge" :class="item.status === 'archived' ? 'text-bg-secondary' : 'text-bg-primary'">
						{{ item.state_label }}
					</span>
				</template>
				<template #cell_actions="{ item }">
					<div class="d-flex justify-content-end gap-2">
						<button v-if="item.can_read_responses" type="button"
							class="btn btn-outline-secondary btn-sm text-nowrap" @click="openResponses(item)">
							Réponses
						</button>
						<button type="button" class="btn btn-outline-primary btn-sm text-nowrap" @click="open(item)">Ouvrir</button>
						<button v-if="item.status === 'active' && item.can_publish" type="button"
							class="btn btn-outline-danger btn-sm text-nowrap" :disabled="store.busy" @click="archive(item)">
							Archiver
						</button>
					</div>
				</template>
				<template #empty>Aucun formulaire ne correspond aux filtres.</template>
			</data-table>

			<p v-else-if="!store.loading" class="text-body-secondary mb-0">
				Aucun formulaire dans les Spaces autorisés.
			</p>
		</template>
	</section>
</template>

<script>
import FormEditor from './FormEditor.vue'
import FormResponsesView from './FormResponsesView.vue'

export default {
	components: { FormEditor, FormResponsesView },
	data() {
		return { spaceId: null, title: '', creating: false, routeSyncId: 0 }
	},
	computed: {
		store() { return this.stores.useAdminFormsStore() },
		routeFormId() {
			const value = Number(this.$route.params.formId)
			return Number.isInteger(value) && value > 0 ? value : null
		},
		isEditorRoute() { return this.$route.name === 'admin-form-edit' },
		isResponsesRoute() { return this.$route.name === 'admin-form-responses' },
		canCreateSpaces() { return this.store.spaces.filter(space => space.can_create) },
		fields() {
			return [
				{ key: 'admin_title', label: 'Titre', filter: 'search', sortable: true },
				{ key: 'space_title', label: 'Space', filter: 'select', sortable: true },
				{ key: 'state_label', label: 'État', filter: 'select', sortable: true },
				{ key: 'updated', label: 'Modifié', sortable: true },
				{ key: 'actions', label: '', class: 'text-end' },
			]
		},
		items() {
			return this.store.forms.map(form => ({
				...form,
				space_title: this.spaceTitle(form.space_id),
				state_label: this.stateLabel(form),
			}))
		},
	},
	watch: {
		canCreateSpaces: {
			immediate: true,
			handler(spaces) {
				if (!this.spaceId && spaces.length) this.spaceId = spaces[0].id
			},
		},
		'$route'() { this.syncRoute() },
	},
	async mounted() {
		await this.store.load()
		this.syncRoute()
		this.removeFormsGuard = this.$router.beforeEach(async (to, from) => {
			if (from.name === 'admin-form-edit') {
				const editor = this.$refs.formEditor
				if (editor?.canLeave && !await editor.canLeave()) return false
			}

			if (from.name === 'admin-form-responses') {
				const view = this.$refs.formResponsesView
				if (view?.canLeave && !await view.canLeave()) return false
			}

			return true
		})
	},
	beforeUnmount() {
		this.removeFormsGuard?.()
	},
	methods: {
		spaceTitle(spaceId) {
			return this.store.spaces.find(space => space.id === spaceId)?.title ?? `Space ${spaceId}`
		},
		stateLabel(form) {
			if (form.status === 'archived') return 'Archivé'
			if (form.draft_version_id) return form.published_version_id ? 'Brouillon et publié' : 'Brouillon'
			return form.published_version_id ? 'Publié' : 'Vide'
		},
		async syncRoute() {
			const token = ++this.routeSyncId
			const name = this.$route.name

			if (name === 'admin-form-edit') {
				const formId = this.routeFormId

				if (!formId) {
					this.backToForms()
					return
				}

				if (this.store.current?.form?.id !== formId) {
					const opened = await this.store.open(formId)

					if (token !== this.routeSyncId) return
					if (!opened) {
						this.backToForms()
						return
					}
				}

				this.store.loadTypes()
				return
			}

			if (name === 'admin-form-responses') {
				if (!this.routeFormId) {
					this.backToForms()
					return
				}

				this.store.close()
				return
			}

			this.store.close()
		},
		async create() {
			if (!this.title.trim() || !this.spaceId) return
			this.creating = true
			const created = await this.store.create(this.spaceId, this.title)
			this.creating = false
			if (!created) return

			this.title = ''
			const formId = this.store.current?.form?.id
			if (formId) this.$router.push({ name: 'admin-form-edit', params: { formId } })
		},
		open(form) {
			this.$router.push({ name: 'admin-form-edit', params: { formId: form.id } })
		},
		openResponses(form) {
			this.$router.push({ name: 'admin-form-responses', params: { formId: form.id } })
		},
		openCurrentResponses() {
			const formId = this.store.current?.form?.id
			if (formId) this.openResponses({ id: formId })
		},
		backToForms() {
			if (this.$route.name === 'admin-page' && this.$route.params.page === 'forms') return
			this.$router.push({ name: 'admin-page', params: { page: 'forms' } })
		},
		async archive(form) {
			if (!await this.askYesNoAsync(`Archiver « ${form.admin_title} » ? Les versions, réponses et liaisons sont conservées.`)) return
			if (await this.store.open(form.id)) await this.store.archive()
			this.store.close()
		},
	},
}
</script>
