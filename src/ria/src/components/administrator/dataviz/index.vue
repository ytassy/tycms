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
			<router-link class="nav-link" :class="{ active: activeTab === 'dashboards' }"
				:to="{ name: 'admin-dataviz-dashboards' }">
				<i class="fa-solid fa-table-columns me-1"></i>Tableaux de bord
			</router-link>
			<router-link class="nav-link" :class="{ active: activeTab === 'charts' }"
				:to="{ name: 'admin-dataviz-charts' }">
				<i class="fa-solid fa-chart-line me-1"></i>Graphiques
			</router-link>
			<router-link class="nav-link" :class="{ active: activeTab === 'datasets' }"
				:to="{ name: 'admin-dataviz-datasets' }">
				<i class="fa-solid fa-database me-1"></i>Datasets
			</router-link>
		</nav>

		<div v-if="loading" class="py-3"><spinner /></div>

		<template v-else>
			<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

			<dashboard-editor v-if="isDashboardEditor" :directory="directory"
				:dashboard-id="routeDashboardId" @saved="onDashboardSaved" @close="closeDashboardEditor" />

			<dataset-editor v-else-if="isDatasetEditor" :directory="directory" :dataset-id="routeDatasetId"
				@saved="onDatasetSaved" @close="closeDatasetEditor" />

			<chart-editor v-else-if="isChartEditor" :directory="directory" :chart-id="routeChartId"
				@saved="onChartSaved" @close="closeChartEditor" />

			<dataset-list v-else-if="activeTab === 'datasets'" :directory="directory"
				@create="createDataset" @edit="editDataset" />

			<chart-list v-else-if="activeTab === 'charts'" :directory="directory"
				@create="createChart" @edit="editChart" />

			<dashboard-list v-else :directory="directory" @create="createDashboard" @edit="editDashboard" />
		</template>
	</section>
</template>

<script>
import ChartEditor from './ChartEditor.vue'
import ChartList from './ChartList.vue'
import DashboardEditor from './DashboardEditor.vue'
import DashboardList from './DashboardList.vue'
import DatasetEditor from './DatasetEditor.vue'
import DatasetList from './DatasetList.vue'

export default {
	components: { ChartEditor, ChartList, DashboardEditor, DashboardList, DatasetEditor, DatasetList },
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
			if (name === 'admin-dataviz-charts' || name.startsWith('admin-dataviz-chart-')) return 'charts'
			if (name === 'admin-dataviz-dashboards' || name.startsWith('admin-dataviz-dashboard-')) return 'dashboards'
			return 'datasets'
		},
		isDatasetEditor() {
			return this.$route.name === 'admin-dataviz-dataset-new'
				|| this.$route.name === 'admin-dataviz-dataset-edit'
		},
		isChartEditor() {
			return this.$route.name === 'admin-dataviz-chart-new'
				|| this.$route.name === 'admin-dataviz-chart-edit'
		},
		isDashboardEditor() {
			return this.$route.name === 'admin-dataviz-dashboard-new'
				|| this.$route.name === 'admin-dataviz-dashboard-edit'
		},
		routeDatasetId() {
			const value = Number(this.$route.params.datasetId)
			return Number.isInteger(value) && value > 0 ? value : null
		},
		routeChartId() {
			const value = Number(this.$route.params.chartId)
			return Number.isInteger(value) && value > 0 ? value : null
		},
		routeDashboardId() {
			const value = Number(this.$route.params.dashboardId)
			return Number.isInteger(value) && value > 0 ? value : null
		},
	},
	watch: {
		'$route.name'(name) {
			this.redirectToDefaultTab(name)
		},
		'$route.params.page'() {
			this.redirectToDefaultTab(this.$route.name)
		},
	},
	async mounted() {
		await this.load()
		this.redirectToDefaultTab(this.$route.name)
	},
	methods: {
		redirectToDefaultTab(name) {
			const genericDataviz = name === 'admin-page'
				&& this.$route.params.page === 'dataviz'

			if (name === 'admin-dataviz' || genericDataviz) {
				this.$router.replace({ name: 'admin-dataviz-dashboards' })
			}
		},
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
		async onDatasetSaved() {
			// Recharger sans masquer l'éditeur : le formulaire reste en place.
			await this.load(true)
		},
		onChartSaved() {
			// La liste des graphiques se recharge à son montage.
		},
		createDataset() {
			this.$router.push({ name: 'admin-dataviz-dataset-new' })
		},
		editDataset(dataset) {
			const id = Number(String(dataset.id || '').replace('sql:', ''))
			if (!Number.isInteger(id) || id <= 0) return
			this.$router.push({ name: 'admin-dataviz-dataset-edit', params: { datasetId: id } })
		},
		closeDatasetEditor() {
			this.$router.push({ name: 'admin-dataviz-datasets' })
		},
		createChart() {
			this.$router.push({ name: 'admin-dataviz-chart-new' })
		},
		editChart(chart) {
			const id = Number(chart?.id)
			if (!Number.isInteger(id) || id <= 0) return
			this.$router.push({ name: 'admin-dataviz-chart-edit', params: { chartId: id } })
		},
		closeChartEditor() {
			this.$router.push({ name: 'admin-dataviz-charts' })
		},
		onDashboardSaved() {
			// La liste des dashboards se recharge à son montage.
		},
		createDashboard() {
			this.$router.push({ name: 'admin-dataviz-dashboard-new' })
		},
		editDashboard(dashboard) {
			const id = Number(dashboard?.id)
			if (!Number.isInteger(id) || id <= 0) return
			this.$router.push({ name: 'admin-dataviz-dashboard-edit', params: { dashboardId: id } })
		},
		closeDashboardEditor() {
			this.$router.push({ name: 'admin-dataviz-dashboards' })
		},
	},
}
</script>
