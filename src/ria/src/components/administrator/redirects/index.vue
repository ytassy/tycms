<template>
	<section>
		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
			<div>
				<p class="text-body-secondary mb-0">
					Space courant : <strong>{{ spaceTitle }}</strong>. Une source est comparée exactement au chemin demandé, query comprise.
				</p>
			</div>
			<button type="button" class="btn btn-outline-primary btn-sm" :disabled="store.busy" @click="reset">Nouvelle redirection</button>
		</div>

		<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>
		<div v-if="success" class="alert alert-success" role="status">{{ success }}</div>

		<section class="card mb-4">
			<div class="card-body">
				<h2 class="h5">{{ form.id ? 'Modifier la redirection' : 'Ajouter une redirection' }}</h2>
				<p class="form-text">
					La source doit commencer par <code>/</code> et inclure la query si elle fait partie de l’URL.
					La destination est une URL interne du site. 301 = permanent, 302 = temporaire.
				</p>

				<form class="row g-3 align-items-end" @submit.prevent="save">
					<div class="col-12 col-lg-5">
						<label class="form-label" for="redirect-source">Chemin source</label>
						<input id="redirect-source" v-model.trim="form.source" class="form-control" type="text"
							placeholder="/ancienne-url?param=1" autocomplete="off" required>
					</div>
					<div class="col-12 col-lg-5">
						<label class="form-label" for="redirect-target">Destination interne</label>
						<input id="redirect-target" v-model.trim="form.target" class="form-control" type="text"
							placeholder="/fr/nouvelle-url" autocomplete="off" required>
					</div>
					<div class="col-6 col-lg-1">
						<label class="form-label" for="redirect-status">Code</label>
						<select id="redirect-status" v-model.number="form.status" class="form-select">
							<option :value="301">301</option>
							<option :value="302">302</option>
						</select>
					</div>
					<div class="col-6 col-lg-1">
						<div class="form-check form-switch mb-2">
							<input id="redirect-active" v-model="form.active" class="form-check-input" type="checkbox">
							<label class="form-check-label" for="redirect-active">Active</label>
						</div>
					</div>
					<div class="col-12 d-flex gap-2">
						<button type="submit" class="btn btn-primary ctrl-s" :disabled="store.busy">
							<span v-if="store.busy" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
							{{ form.id ? 'Enregistrer' : 'Ajouter' }}
						</button>
						<button v-if="form.id" type="button" class="btn btn-outline-secondary" :disabled="store.busy" @click="reset">Annuler</button>
					</div>
				</form>
			</div>
		</section>

		<div v-if="store.loading && !store.items.length" class="py-3"><spinner /></div>
		<data-table v-else class="redirects-data-table" :fields="fields" :items="items" :pagination-enabled="true"
			:initial-per-page="20" :row-hover="true" :filters-default-opened="true" :auto-scroll-enabled="true"
			default-sort-key="source" table-class="align-middle">
			<template #cell_source="{ item }"><code>{{ item.source }}</code></template>
			<template #cell_target="{ item }"><code>{{ item.target }}</code></template>
			<template #cell_status="{ item }">
				<span class="badge" :class="item.status === 301 ? 'text-bg-primary' : 'text-bg-secondary'">{{ item.status }}</span>
			</template>
			<template #cell_active="{ item }">
				<span class="badge" :class="item.active ? 'text-bg-success' : 'text-bg-secondary'">{{ item.active ? 'Active' : 'Inactive' }}</span>
			</template>
			<template #cell_lastHitAt="{ item }">{{ formatDate(item.lastHitAt) }}</template>
			<template #cell_actions="{ item }">
				<div class="d-flex justify-content-end gap-2">
					<button type="button" class="btn btn-outline-primary btn-sm" :disabled="store.busy" @click="edit(item)">Modifier</button>
					<button type="button" class="btn btn-outline-danger btn-sm" :disabled="store.busy" @click="remove(item)">Supprimer</button>
				</div>
			</template>
			<template #empty>Aucune redirection pour ce Space.</template>
		</data-table>
	</section>
</template>

<script>
export default {
	props: {
		active: { type: Boolean, default: true },
	},
	data() {
		return {
			success: '',
			form: { id: null, source: '', target: '', status: 301, active: true },
			fields: [
				{ key: 'source', label: 'Source', filter: 'search', sortable: true },
				{ key: 'target', label: 'Destination', filter: 'search', sortable: true },
				{ key: 'status', label: 'Code', filter: 'select', sortable: true },
				{ key: 'active', label: 'État', filter: 'select', sortable: true },
				{ key: 'hits', label: 'Hits', sortable: true },
				{ key: 'lastHitAt', label: 'Dernier hit', sortable: true },
				{ key: 'actions', label: '', class: 'text-end' },
			],
		}
	},
	computed: {
		store() { return this.stores.useAdminRedirectsStore() },
		items() { return this.store.items.map(item => ({ ...item, lastHitAt: item.lastHitAt ?? '' })) },
		spaceTitle() { return this.conf.getSpace()?.title ?? '—' },
	},
	mounted() { if (this.active) this.store.load() },
	watch: {
		active(now) { if (now) this.store.load() },
	},
	methods: {
		reset() {
			this.success = ''
			this.form = { id: null, source: '', target: '', status: 301, active: true }
		},
		edit(item) {
			this.success = ''
			this.form = { id: item.id, source: item.source, target: item.target, status: item.status, active: item.active }
		},
		formatDate(value) {
			if (!value) return '—'
			const date = new Date(value)
			return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString('fr-FR')
		},
		async save() {
			this.success = ''
			if (!this.form.source || !this.form.target) {
				this.store.error = 'Le chemin source et la destination sont obligatoires.'
				return
			}
			const saved = await this.store.save({
				id: this.form.id,
				source: this.form.source,
				target: this.form.target,
				status: this.form.status,
				active: this.form.active,
			})
			if (!saved) return
			const wasEditing = this.form.id !== null
			this.reset()
			this.success = wasEditing ? 'Redirection enregistrée.' : 'Redirection ajoutée.'
		},
		async remove(item) {
			if (!await this.askYesNoAsync(`Supprimer la redirection « ${item.source} » ?`)) return
			this.success = ''
			if (await this.store.remove(item.id)) this.success = 'Redirection supprimée.'
		},
	},
}
</script>

<style scoped>
.redirects-data-table { width: 100%; }
.redirects-data-table :deep(code) { white-space: nowrap; }
</style>
