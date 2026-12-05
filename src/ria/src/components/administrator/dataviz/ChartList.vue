<template>
	<div>
		<div class="d-flex align-items-center gap-2 flex-wrap mb-3">
			<div>
				<h2 class="h4 mb-1">Graphiques</h2>
				<p class="text-body-secondary mb-0">
					Un graphique agrège les colonnes d’un dataset autorisé dans ce Space.
				</p>
			</div>
			<div class="ms-auto d-flex gap-2">
				<button type="button" class="btn btn-outline-secondary btn-sm" @click="load">Recharger</button>
				<button v-if="canEdit" type="button" class="btn btn-primary" @click="$emit('create')">
					<i class="fa-solid fa-plus me-1"></i>Nouveau graphique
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
							<th>Graphique</th>
							<th>Dataset</th>
							<th>Type</th>
							<th>Modifié</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="chart in charts" :key="chart.id">
							<td>
								<div class="fw-semibold">{{ chart.title }}</div>
								<div v-if="chart.description" class="small text-body-secondary">{{ chart.description }}</div>
							</td>
							<td><code class="small">{{ datasetLabel(chart.dataset_ref) }}</code></td>
							<td>{{ typeLabel(chart.type) }}</td>
							<td class="text-nowrap">{{ chart.updated ?? '—' }}</td>
							<td class="text-end">
								<button v-if="canEditChart(chart)" type="button" class="btn btn-outline-primary btn-sm text-nowrap"
									@click="$emit('edit', chart)">
									Modifier
								</button>
							</td>
						</tr>
						<tr v-if="!charts.length">
							<td colspan="5" class="text-body-secondary">Aucun graphique dans ce Space.</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
	</div>
</template>

<script>
const TYPE_LABELS = {
	line: 'Courbe',
	bar: 'Barres',
	area: 'Aire',
	pie: 'Camembert',
	table: 'Tableau',
	number: 'Nombre',
}

export default {
	props: {
		directory: { type: Object, required: true },
	},
	emits: ['create', 'edit'],
	data() {
		return {
			loading: true,
			error: '',
			charts: [],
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
				const data = await this.api.get('/administrator/api/dataviz/charts')
				this.charts = data.charts ?? []
				this.canEdit = data.can_edit === true
				this.error = ''
			} catch (error) {
				this.error = 'Impossible de charger les graphiques.'
			} finally {
				this.loading = false
			}
		},
		datasetLabel(datasetRef) {
			const dataset = (this.directory.datasets ?? []).find(item => item.id === datasetRef)
			return dataset?.label ?? datasetRef
		},
		typeLabel(type) {
			return TYPE_LABELS[type] ?? type
		},
		canEditChart(chart) {
			// Un dataset SQL n’est visible qu’avec la permission SQL : ne pas
			// ouvrir un éditeur vide pour un compte qui ne peut pas le lire.
			return this.canEdit
				&& (this.directory.datasets ?? []).some(dataset => dataset.id === chart.dataset_ref)
		},
	},
}
</script>
