<template>
	<section>
		<div class="d-flex align-items-start gap-2 flex-wrap">
			<div>
				<h1>Dataviz</h1>
				<p class="mb-0">
					Datasets, graphiques et tableaux de bord du Space courant.
				</p>
			</div>
			<div class="ms-auto d-flex align-items-center gap-2">
				<span v-if="directory.space" class="badge text-bg-light">
					<i class="fa-solid fa-building me-1"></i>{{ directory.space.title }}
				</span>
				<button type="button" class="btn btn-outline-secondary btn-sm" @click="load">
					<i class="fa-solid fa-rotate me-1"></i>Recharger
				</button>
			</div>
		</div>

		<nav class="nav nav-tabs mt-3 mb-3">
			<router-link class="nav-link" :class="{ active: activeTab === 'datasets' }"
				:to="{ name: 'admin-dataviz-datasets' }">
				<i class="fa-solid fa-database me-1"></i>Datasets
			</router-link>
			<router-link class="nav-link" :class="{ active: activeTab === 'charts' }"
				:to="{ name: 'admin-dataviz-charts' }">
				<i class="fa-solid fa-chart-line me-1"></i>Graphiques
			</router-link>
			<router-link class="nav-link" :class="{ active: activeTab === 'dashboards' }"
				:to="{ name: 'admin-dataviz-dashboards' }">
				<i class="fa-solid fa-table-columns me-1"></i>Tableaux de bord
			</router-link>
		</nav>

		<div v-if="loading" class="py-3"><spinner /></div>

		<template v-else>
			<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

			<dataset-editor v-if="isDatasetEditor" :directory="directory" :dataset-id="routeDatasetId"
				@saved="onSaved" @close="closeEditor" />

			<dataset-list v-else-if="activeTab === 'datasets'" :directory="directory"
				@create="createDataset" @edit="editDataset" />

			<div v-else class="card">
				<div class="card-body text-body-secondary">
					<template v-if="activeTab === 'charts'">
						<i class="fa-solid fa-chart-line me-1"></i>
						Les graphiques seront disponibles au prochain lot. Le catalogue des datasets est déjà prêt.
					</template>
					<template v-else>
						<i class="fa-solid fa-table-columns me-1"></i>
						Les tableaux de bord seront disponibles après les graphiques.
					</template>
				</div>
			</div>
		</template>
	</section>
</template>

<script>
import DatasetEditor from './DatasetEditor.vue'
import DatasetList from './DatasetList.vue'

export default {
	components: { DatasetEditor, DatasetList },
	data() {
		return {
			loading: true,
			error: '',
			directory: {
				datasets: [],
				can_sql: false,
				can_edit: false,
				sql_token_configured: false,
				sql_unlocked: false,
				space: null,
			},
		}
	},
	computed: {
		activeTab() {
			const name = this.$route.name || ''
			if (name === 'admin-dataviz-charts') return 'charts'
			if (name === 'admin-dataviz-dashboards') return 'dashboards'
			return 'datasets'
		},
		isDatasetEditor() {
			return this.$route.name === 'admin-dataviz-dataset-new'
				|| this.$route.name === 'admin-dataviz-dataset-edit'
		},
		routeDatasetId() {
			const value = Number(this.$route.params.datasetId)
			return Number.isInteger(value) && value > 0 ? value : null
		},
	},
	watch: {
		'$route.name'(name) {
			if (name === 'admin-dataviz') {
				this.$router.replace({ name: 'admin-dataviz-datasets' })
			}
		},
	},
	async mounted() {
		await this.load()
		if (this.$route.name === 'admin-dataviz') {
			this.$router.replace({ name: 'admin-dataviz-datasets' })
		}
	},
	methods: {
		async load(silent = false) {
			if (!silent) this.loading = true
			try {
				this.directory = await this.api.get('/administrator/api/dataviz')
				this.error = ''
			} catch (error) {
				this.error = 'Impossible de charger Dataviz.'
			} finally {
				if (!silent) this.loading = false
			}
		},
		async onSaved() {
			// Recharger sans masquer l'éditeur : le formulaire reste en place.
			await this.load(true)
		},
		createDataset() {
			this.$router.push({ name: 'admin-dataviz-dataset-new' })
		},
		editDataset(dataset) {
			const id = Number(String(dataset.id || '').replace('sql:', ''))
			if (!Number.isInteger(id) || id <= 0) return
			this.$router.push({ name: 'admin-dataviz-dataset-edit', params: { datasetId: id } })
		},
		closeEditor() {
			this.$router.push({ name: 'admin-dataviz-datasets' })
		},
	},
}
</script>
