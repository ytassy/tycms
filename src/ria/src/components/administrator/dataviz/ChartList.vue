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

		<data-table v-else :fields="fields" :items="charts" :pagination-enabled="true"
			:row-hover="true" :clickable-row="true" table-class="align-middle w-auto"
			item-key-property-name="id" @click:row="openChart">
			<template #cell_title="{ item }">
				<div class="fw-semibold">{{ item.title }}</div>
				<div v-if="item.description" class="small text-body-secondary">{{ item.description }}</div>
			</template>
			<template #cell_dataset_ref="{ item }">
				<code class="small">{{ datasetLabel(item.dataset_ref) }}</code>
			</template>
			<template #cell_type="{ item }">{{ typeLabel(item.type) }}</template>
			<template #cell_updated="{ item }">
				<span class="text-nowrap">{{ item.updated ?? '—' }}</span>
			</template>
			<template #cell_actions="{ item }">
				<button v-if="canEditChart(item)" type="button" class="btn btn-outline-primary btn-sm text-nowrap"
					@click.stop="$emit('edit', item)">
					Modifier
				</button>
			</template>
			<template #empty>Aucun graphique dans ce Space.</template>
		</data-table>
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
			fields: [
				{ key: 'title', label: 'Graphique', sortable: true },
				{ key: 'dataset_ref', label: 'Dataset', sortable: true },
				{ key: 'type', label: 'Type', sortable: true },
				{ key: 'updated', label: 'Modifié' },
				{ key: 'actions', label: '', class: 'text-end' },
			],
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
		openChart(chart) {
			// Ouvrir la ligne même en lecture seule : l'éditeur applique ses
			// propres contrôles à l'enregistrement.
			this.$emit('edit', chart)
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
