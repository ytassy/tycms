<template>
	<div>
		<div class="d-flex align-items-center gap-2 flex-wrap mb-3">
			<div>
				<h2 class="h4 mb-1">Tableaux de bord</h2>
				<p class="text-body-secondary mb-0">
					Des onglets, des paramètres et des widgets de graphiques pour un Space.
				</p>
			</div>
			<div class="ms-auto d-flex gap-2">
				<button type="button" class="btn btn-outline-secondary btn-sm" @click="load">Recharger</button>
				<button v-if="canEdit" type="button" class="btn btn-primary" @click="$emit('create')">
					<i class="fa-solid fa-plus me-1"></i>Nouveau dashboard
				</button>
			</div>
		</div>

		<div v-if="error" class="alert alert-danger">{{ error }}</div>

		<div v-if="!loading" class="d-flex flex-wrap align-items-center gap-3 mb-3" role="group" aria-label="Filtrer par statut">
			<div class="form-check form-switch mb-0">
				<input id="dashboards-filter-archived" v-model="showArchived" class="form-check-input" type="checkbox">
				<label class="form-check-label" for="dashboards-filter-archived">Afficher les archivés</label>
			</div>
			<div class="form-check form-switch mb-0">
				<input id="dashboards-filter-trashed" v-model="showTrashed" class="form-check-input" type="checkbox">
				<label class="form-check-label" for="dashboards-filter-trashed">Afficher la corbeille</label>
			</div>
		</div>

		<div v-if="loading" class="py-3"><spinner /></div>

		<data-table v-else :fields="fields" :items="filteredDashboards" :pagination-enabled="true"
			:row-hover="true" :clickable-row="true" table-class="align-middle w-auto"
			item-key-property-name="id" @click:row="openDashboard">
			<template #cell_title="{ item }">
				<div class="fw-semibold">{{ item.title }}</div>
				<div v-if="item.description" class="small text-body-secondary">{{ item.description }}</div>
			</template>
			<template #cell_status="{ item }"><item_status :status="item.status" /></template>
			<template #cell_required_role_id="{ item }">
				<span v-if="item.is_public" class="badge text-bg-danger">
					<i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
					{{ item.status === 1 ? 'Public' : 'Public si publié' }} —
					{{ item.required_role_id ? 'rôle Invité' : 'aucun rôle' }}
				</span>
				<span v-else class="badge text-bg-warning">{{ roleLabel(item.required_role_id) }}</span>
			</template>
			<template #cell_updated="{ item }">
				<span class="text-nowrap">{{ item.updated ?? '—' }}</span>
			</template>
			<template #cell_actions="{ item }">
				<div class="d-flex justify-content-end align-items-center" @click.stop>
					<button v-if="canEdit" type="button" class="btn btn-outline-primary btn-sm text-nowrap"
						@click="$emit('edit', item)">
						Ouvrir
					</button>
					<div v-if="canEdit" class="btn-group btn-group-sm ms-1">
						<button type="button" class="btn btn-outline-secondary dropdown-toggle"
							title="Changer le statut" :disabled="processingId !== null"
							data-bs-toggle="dropdown" aria-expanded="false">
							<i class="fa-solid fa-pen" aria-hidden="true"></i>
							<span class="visually-hidden">Changer le statut</span>
						</button>
						<ul class="dropdown-menu dropdown-menu-end">
							<li v-for="status in statuses" :key="status">
								<button type="button" class="dropdown-item"
									:disabled="processingId !== null || item.status === status"
									@click="changeStatus(item, status)">
									<item_status :status="status" />
								</button>
							</li>
						</ul>
					</div>
					<span v-if="canEdit && item.status === -2" class="ms-2">
						<delete_btn text_class="text-danger"
							:confirm_text="`Supprimer définitivement « ${item.title} » ?`"
							@click="deleteDashboard(item)" />
					</span>
				</div>
			</template>
			<template #empty>Aucun dashboard dans ce Space.</template>
		</data-table>
	</div>
</template>

<script>
export default {
	props: {
		directory: { type: Object, required: true },
	},
	emits: ['create', 'edit'],
	data() {
		return {
			loading: true,
			error: '',
			dashboards: [],
			roles: [],
			canEdit: false,
			processingId: null,
			showArchived: false,
			showTrashed: false,
			statuses: [1, 0, -1, -2],
			fields: [
				{ key: 'title', label: 'Dashboard', sortable: true },
				{ key: 'status', label: 'Statut', sortable: true },
				{ key: 'tabs_count', label: 'Onglets', sortable: true },
				{ key: 'widgets_count', label: 'Widgets', sortable: true },
				{ key: 'required_role_id', label: 'Rôle requis' },
				{ key: 'updated', label: 'Modifié' },
				{ key: 'actions', label: '', class: 'text-end' },
			],
		}
	},
	computed: {
		filteredDashboards() {
			// Masquer par défaut les archives et la corbeille, comme les pages.
			return this.dashboards.filter(dashboard => dashboard.status === 1
				|| dashboard.status === 0
				|| (dashboard.status === -1 && this.showArchived)
				|| (dashboard.status === -2 && this.showTrashed))
		},
	},
	async mounted() {
		await this.load()
	},
	methods: {
		async load() {
			this.loading = true
			try {
				const data = await this.api.get('/administrator/api/dataviz/dashboards')
				this.dashboards = data.dashboards ?? []
				this.roles = data.roles ?? []
				this.canEdit = data.can_edit === true
				this.error = ''
			} catch (error) {
				this.error = 'Impossible de charger les dashboards.'
			} finally {
				this.loading = false
			}
		},
		roleLabel(roleId) {
			const role = this.roles.find(item => item.id === roleId)
			return role ? role.name : `Rôle ${roleId}`
		},
		openDashboard(dashboard) {
			if (this.canEdit) this.$emit('edit', dashboard)
		},
		async process(dashboard, action) {
			if (this.processingId !== null) return
			this.processingId = dashboard.id
			this.error = ''
			try {
				await action()
				await this.load()
			} catch (error) {
				this.error = error?.response?.data?.message || 'L’opération a échoué.'
			} finally {
				this.processingId = null
			}
		},
		async changeStatus(dashboard, status) {
			await this.process(dashboard, () => this.api.post(
				`/administrator/api/dataviz/dashboards/${dashboard.id}/status`,
				{ data: { status } },
				false,
			))
		},
		async deleteDashboard(dashboard) {
			await this.process(dashboard, () => this.api.post(
				`/administrator/api/dataviz/dashboards/${dashboard.id}/delete`,
				{},
				false,
			))
		},
	},
}
</script>
