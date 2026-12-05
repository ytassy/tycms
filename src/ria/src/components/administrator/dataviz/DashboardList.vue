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

		<div v-if="loading" class="py-3"><spinner /></div>

		<div v-else class="card">
			<div class="table-responsive">
				<table class="table align-middle mb-0">
					<thead>
						<tr>
							<th>Dashboard</th>
							<th>Onglets</th>
							<th>Widgets</th>
							<th>Rôle requis</th>
							<th>Modifié</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="dashboard in dashboards" :key="dashboard.id">
							<td>
								<div class="fw-semibold">{{ dashboard.title }}</div>
								<div v-if="dashboard.description" class="small text-body-secondary">
									{{ dashboard.description }}
								</div>
							</td>
							<td>{{ dashboard.tabs_count }}</td>
							<td>{{ dashboard.widgets_count }}</td>
							<td>
								<span v-if="dashboard.required_role_id" class="badge text-bg-warning">
									{{ roleLabel(dashboard.required_role_id) }}
								</span>
								<span v-else class="text-body-secondary small">Tous les comptes autorisés</span>
							</td>
							<td class="text-nowrap">{{ dashboard.updated ?? '—' }}</td>
							<td class="text-end">
								<button v-if="canEdit" type="button" class="btn btn-outline-primary btn-sm text-nowrap"
									@click="$emit('edit', dashboard)">
									Ouvrir
								</button>
							</td>
						</tr>
						<tr v-if="!dashboards.length">
							<td colspan="6" class="text-body-secondary">Aucun dashboard dans ce Space.</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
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
		}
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
	},
}
</script>
