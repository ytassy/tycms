<template>
	<div>
		<h2 class="h5 mb-3">Widgets</h2>

		<div v-if="!charts.length" class="alert alert-info">
			Aucun chart disponible. Créez d’abord un graphique dans l’onglet Graphiques.
		</div>

		<div v-else class="d-flex gap-2 mb-3">
			<select v-model.number="chartToAdd" class="form-select form-select-sm">
				<option v-for="chart in charts" :key="chart.id" :value="chart.id">
					{{ chart.title }}<template v-if="chart.dataset_ref"> · {{ datasetLabel(chart.dataset_ref) }}</template>
				</option>
			</select>
			<button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" @click="addWidget">
				<i class="fa-solid fa-plus me-1"></i>Ajouter
			</button>
		</div>

		<p v-if="!form.widgets.length" class="text-body-secondary">
			Aucun widget. Ajoutez un chart, puis choisissez son onglet et sa largeur.
		</p>

		<div v-for="(widget, index) in form.widgets" :key="widget.id" class="dashboard-widget-card">
			<div class="d-flex align-items-center gap-2 mb-2">
				<span class="badge text-bg-light text-nowrap">#{{ index + 1 }}</span>
				<strong class="text-truncate flex-grow-1">{{ widget.title || 'Widget' }}</strong>
				<button type="button" class="btn btn-link btn-sm p-0" :disabled="index === 0"
					title="Monter le widget" aria-label="Monter le widget" @click="moveWidget(index, -1)">
					<i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
				</button>
				<button type="button" class="btn btn-link btn-sm p-0"
					:disabled="index >= form.widgets.length - 1" title="Descendre le widget"
					aria-label="Descendre le widget" @click="moveWidget(index, 1)">
					<i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
				</button>
				<button type="button" class="btn btn-outline-danger btn-sm"
					@click="removeWidget(index)">Retirer</button>
			</div>

			<div class="row g-2">
				<div class="col-12">
					<label class="form-label">Chart</label>
					<select v-model.number="widget.chart_id" class="form-select form-select-sm"
						@change="onChartChange(widget)">
						<option v-for="chart in charts" :key="chart.id" :value="chart.id">
							{{ chart.title }}
						</option>
					</select>
				</div>
				<div class="col-6">
					<label class="form-label">Onglet</label>
					<select v-model="widget.tab_id" class="form-select form-select-sm">
						<option v-for="tab in form.tabs" :key="tab.id" :value="tab.id">{{ tab.title }}</option>
					</select>
				</div>
				<div class="col-6">
					<label class="form-label">Largeur (1 à 12)</label>
					<input v-model.number="widget.width" type="number" min="1" max="12"
						class="form-control form-control-sm">
				</div>
				<div class="col-12">
					<label class="form-label">Titre affiché</label>
					<input v-model="widget.title" class="form-control form-control-sm" maxlength="100">
				</div>

				<div class="col-12">
					<div class="d-flex align-items-center gap-2 mt-2">
						<label class="form-label mb-0">Mappage des paramètres</label>
						<span v-if="!datasetFor(widget)" class="badge text-bg-warning">Dataset indisponible</span>
					</div>

					<p v-if="!datasetParameters(widget).length" class="form-text mb-0">
						Ce dataset ne déclare aucun paramètre.
					</p>

					<div v-for="parameter in datasetParameters(widget)" :key="parameter.name"
						class="row g-2 align-items-center mt-1">
						<div class="col-6">
							<span class="small">{{ parameter.label }} <code class="small">{{ parameter.name }}</code></span>
						</div>
						<div class="col-6">
							<select :value="(widget.bindings ?? {})[parameter.name] || ''"
								class="form-select form-select-sm"
								@change="setBinding(widget, parameter.name, $event.target.value)">
								<option value="">Non mappé</option>
								<option v-for="dashboardParameter in form.parameters"
									:key="dashboardParameter.name" :value="dashboardParameter.name">
									{{ dashboardParameter.label || dashboardParameter.name }}
								</option>
							</select>
						</div>
					</div>

					<p v-if="datasetParameters(widget).length && !form.parameters.length"
						class="form-text text-warning mb-0">
						Ajoutez d’abord un paramètre au dashboard.
					</p>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
export default {
	props: {
		form: { type: Object, required: true },
		charts: { type: Array, default: () => [] },
		directory: { type: Object, required: true },
	},
	data() {
		return {
			chartToAdd: null,
		}
	},
	watch: {
		charts: {
			immediate: true,
			handler(charts) {
				if (!charts.length) {
					this.chartToAdd = null
					return
				}

				if (!charts.some(chart => chart.id === this.chartToAdd)) {
					this.chartToAdd = charts[0].id
				}
			},
		},
	},
	methods: {
		datasetLabel(datasetRef) {
			return (this.directory.datasets ?? []).find(dataset => dataset.id === datasetRef)?.label ?? datasetRef
		},
		datasetFor(widget) {
			const chart = this.charts.find(item => item.id === widget.chart_id)
			if (!chart) return null
			return (this.directory.datasets ?? []).find(dataset => dataset.id === chart.dataset_ref) ?? null
		},
		datasetParameters(widget) {
			return this.datasetFor(widget)?.parameters ?? []
		},
		addWidget() {
			const chart = this.charts.find(item => item.id === this.chartToAdd)
			if (!chart) return

			this.form.widgets.push({
				id: 'w-' + Math.random().toString(36).slice(2, 8),
				chart_id: chart.id,
				tab_id: this.form.tabs[0]?.id ?? 'main',
				title: chart.title,
				width: 6,
				bindings: {},
			})
		},
		onChartChange(widget) {
			const chart = this.charts.find(item => item.id === widget.chart_id)
			widget.bindings = {}
			if (chart) widget.title = chart.title
		},
		setBinding(widget, target, source) {
			if (!widget.bindings) widget.bindings = {}
			if (source === '') delete widget.bindings[target]
			else widget.bindings[target] = source
		},
		moveWidget(index, offset) {
			const widgets = this.form.widgets
			const target = index + offset
			if (target < 0 || target >= widgets.length) return
			;[widgets[index], widgets[target]] = [widgets[target], widgets[index]]
		},
		removeWidget(index) {
			this.form.widgets.splice(index, 1)
		},
	},
}
</script>

<style scoped>
.dashboard-widget-card {
	padding: .75rem;
	margin-bottom: .75rem;
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .5rem;
	background: var(--bs-tertiary-bg, #f8f9fb);
}

.form-label {
	font-size: .82rem;
	margin-bottom: .25rem;
}
</style>
