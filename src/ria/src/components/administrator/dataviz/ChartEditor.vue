<template>
	<div>
		<div class="d-flex align-items-center gap-2 flex-wrap mb-3">
			<div>
				<h2 class="h4 mb-1">{{ isEditing ? 'Modifier le graphique' : 'Nouveau graphique' }}</h2>
				<p class="text-body-secondary mb-0">
					Le graphique est calculé par le serveur à partir des colonnes du dataset.
				</p>
			</div>
			<button type="button" class="btn btn-outline-secondary ms-auto" @click="$emit('close')">
				<i class="fa-solid fa-arrow-left me-1"></i>Retour
			</button>
		</div>

		<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

		<div v-if="loadingChart" class="py-3"><spinner /></div>

		<template v-else>
			<div class="card">
				<div class="card-body">
					<div class="row g-3">
						<div class="col-md-5">
							<label class="form-label" for="chart-title">Titre</label>
							<input id="chart-title" v-model="form.title" class="form-control" maxlength="255">
						</div>
						<div class="col-md-7">
							<label class="form-label" for="chart-description">Description</label>
							<input id="chart-description" v-model="form.description" class="form-control" maxlength="2000">
						</div>
						<div class="col-md-6">
							<label class="form-label" for="chart-dataset">Dataset</label>
							<select id="chart-dataset" v-model="form.dataset_ref" class="form-select" @change="applyDataset">
								<option value="" disabled>Choisir un dataset</option>
								<option v-for="dataset in directory.datasets" :key="dataset.id" :value="dataset.id">
									{{ dataset.label }} ({{ dataset.origin === 'sql' ? 'SQL' : 'code' }})
								</option>
							</select>
						</div>
						<div class="col-md-3">
							<label class="form-label" for="chart-type">Type</label>
							<select id="chart-type" v-model="form.type" class="form-select" @change="onTypeChange">
								<option v-for="type in availableTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
							</select>
						</div>
						<div class="col-md-3">
							<label class="form-label" for="chart-limit">Limite de points</label>
							<input id="chart-limit" v-model.number="form.limit" type="number" min="1" max="500"
								class="form-control">
						</div>
					</div>

					<template v-if="form.type !== 'number'">
						<hr>
						<div class="row g-3">
							<div class="col-md-6">
								<label class="form-label" for="chart-dimension">Dimension</label>
								<select id="chart-dimension" v-model="form.dimension" class="form-select">
									<option value="" disabled>Choisir une colonne</option>
									<option v-for="column in columns" :key="column.name" :value="column.name">
										{{ column.label }} ({{ column.type }})
									</option>
								</select>
							</div>
							<div v-if="isTemporalDimension" class="col-md-3">
								<label class="form-label" for="chart-granularity">Granularité</label>
								<select id="chart-granularity" v-model="form.date_granularity" class="form-select">
									<option value="day">Jour</option>
									<option value="week">Semaine</option>
									<option value="month">Mois</option>
									<option value="year">Année</option>
								</select>
							</div>
						</div>
					</template>

					<hr>

					<div class="d-flex align-items-center">
						<h3 class="h5 mb-0">Métriques</h3>
						<button type="button" class="btn btn-outline-secondary btn-sm ms-auto"
							:disabled="!canAddMetric" @click="addMetric">
							<i class="fa-solid fa-plus me-1"></i>Ajouter
						</button>
					</div>

					<div v-for="(metric, index) in form.metrics" :key="'metric-' + index"
						class="row g-2 align-items-end mt-1">
						<div class="col-md-3">
							<label class="form-label">Colonne</label>
							<select v-model="metric.column" class="form-select form-select-sm"
								:disabled="metric.aggregation === 'count'" @change="metricColumnChanged(metric)">
								<option v-for="column in metricColumnOptions(metric)" :key="column.name"
									:value="column.name">{{ column.label }}</option>
							</select>
						</div>
						<div class="col-md-3">
							<label class="form-label">Agrégation</label>
							<select v-model="metric.aggregation" class="form-select form-select-sm"
								@change="metricColumnChanged(metric)">
								<option v-for="aggregation in availableAggregations" :key="aggregation.value"
									:value="aggregation.value">{{ aggregation.label }}</option>
							</select>
						</div>
						<div class="col-md-3">
							<label class="form-label">Libellé</label>
							<input v-model="metric.label" class="form-control form-control-sm" maxlength="100"
								placeholder="Automatique">
						</div>
						<div class="col-md-2">
							<button type="button" class="btn btn-outline-danger btn-sm w-100"
								:disabled="form.metrics.length <= 1" @click="removeMetric(index)">Retirer</button>
						</div>
					</div>

					<hr>

					<div class="d-flex align-items-center">
						<h3 class="h5 mb-0">Filtres</h3>
						<button type="button" class="btn btn-outline-secondary btn-sm ms-auto"
							:disabled="form.filters.length >= 10" @click="addFilter">
							<i class="fa-solid fa-plus me-1"></i>Ajouter
						</button>
					</div>

					<p v-if="!form.filters.length" class="text-body-secondary mt-2 mb-0">Aucun filtre.</p>

					<div v-for="(filter, index) in form.filters" :key="'filter-' + index"
						class="row g-2 align-items-end mt-1">
						<div class="col-md-3">
							<label class="form-label">Colonne</label>
							<select v-model="filter.column" class="form-select form-select-sm">
								<option v-for="column in columns" :key="column.name" :value="column.name">
									{{ column.label }}
								</option>
							</select>
						</div>
						<div class="col-md-2">
							<label class="form-label">Opérateur</label>
							<select v-model="filter.operator" class="form-select form-select-sm">
								<option v-for="operator in filterOperators" :key="operator.value"
									:value="operator.value">{{ operator.label }}</option>
							</select>
						</div>
						<div class="col-md-5">
							<label class="form-label">Valeur</label>
							<input v-model="filter.value" class="form-control form-control-sm"
								:placeholder="filterPlaceholder(filter)">
						</div>
						<div class="col-md-2">
							<button type="button" class="btn btn-outline-danger btn-sm w-100"
								@click="removeFilter(index)">Retirer</button>
						</div>
					</div>

					<template v-if="datasetParameters.length">
						<hr>
						<h3 class="h5">Paramètres du dataset</h3>
						<div class="row g-2">
							<div v-for="parameter in datasetParameters" :key="parameter.name" class="col-md-3">
								<label class="form-label">{{ parameter.label }}</label>
								<select v-if="parameter.type === 'boolean'"
									v-model="form.parameters[parameter.name]" class="form-select form-select-sm">
									<option value="">Non renseigné</option>
									<option value="1">Oui</option>
									<option value="0">Non</option>
								</select>
								<select v-else-if="parameter.type === 'select'"
									v-model="form.parameters[parameter.name]" class="form-select form-select-sm">
									<option value="">Non renseigné</option>
									<option v-for="choice in parameter.choices" :key="choice.value"
										:value="choice.value">{{ choice.label }}</option>
								</select>
								<input v-else-if="parameter.type === 'date'"
									v-model="form.parameters[parameter.name]" type="date"
									class="form-control form-control-sm">
								<input v-else-if="parameter.type === 'datetime'"
									v-model="form.parameters[parameter.name]" type="datetime-local"
									class="form-control form-control-sm">
								<input v-else-if="parameter.type === 'number'"
									v-model="form.parameters[parameter.name]" type="number"
									class="form-control form-control-sm">
								<input v-else v-model="form.parameters[parameter.name]"
									class="form-control form-control-sm"
									:placeholder="parameter.type === 'list' ? 'a, b' : ''">
							</div>
						</div>
					</template>

					<hr>

					<div class="d-flex flex-wrap gap-3 align-items-center">
						<div class="form-check" v-if="['line', 'bar', 'area'].includes(form.type)">
							<input id="chart-stacked" v-model="form.options.stacked" class="form-check-input"
								type="checkbox">
							<label class="form-check-label" for="chart-stacked">Empilé</label>
						</div>
						<div class="form-check">
							<input id="chart-legend" v-model="form.options.show_legend" class="form-check-input"
								type="checkbox">
							<label class="form-check-label" for="chart-legend">Légende</label>
						</div>
						<button type="button" class="btn btn-outline-secondary btn-sm ms-auto"
							:disabled="previewing || !canPreview" @click="preview">
							<span v-if="previewing" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
							Aperçu
						</button>
					</div>

					<div v-if="testResult" class="mt-3">
						<div v-if="testResult.truncated" class="alert alert-info py-1">
							Résultat tronqué à {{ testResult.rows.length }} points.
						</div>
						<chart-renderer :type="form.type" :columns="testResult.columns" :rows="testResult.rows"
							:options="form.options" />
					</div>
				</div>

				<div class="card-footer d-flex flex-wrap gap-2 align-items-center">
					<button type="button" class="btn btn-outline-secondary" :disabled="saving || previewing"
						@click="$emit('close')">Retour</button>
					<button v-if="isEditing" type="button" class="btn btn-outline-danger"
						:disabled="saving || previewing" @click="remove">Supprimer</button>
					<div class="ms-auto d-flex gap-2">
						<button type="button" class="btn btn-outline-primary ctrl-s"
							:disabled="saving || previewing || !canSubmit" @click="save(false)">
							<span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
							Enregistrer
						</button>
						<button type="button" class="btn btn-primary"
							:disabled="saving || previewing || !canSubmit" @click="save(true)">
							Enregistrer et fermer
						</button>
					</div>
				</div>
			</div>
		</template>
	</div>
</template>

<script>
import ChartRenderer from './ChartRenderer.vue'

function emptyForm() {
	return {
		title: '',
		description: '',
		dataset_ref: '',
		type: 'line',
		dimension: null,
		date_granularity: 'day',
		metrics: [],
		filters: [],
		limit: 100,
		options: { stacked: false, show_legend: true },
		parameters: {},
	}
}

export default {
	components: { ChartRenderer },
	props: {
		directory: { type: Object, required: true },
		chartId: { type: Number, default: null },
	},
	emits: ['saved', 'close'],
	data() {
		return {
			loadingChart: true,
			form: emptyForm(),
			previewing: false,
			saving: false,
			testResult: null,
			error: '',
			savedChartId: null,
			aggregationOptions: [
				{ value: 'count', label: 'Nombre de lignes' },
				{ value: 'count_distinct', label: 'Valeurs distinctes' },
				{ value: 'sum', label: 'Somme' },
				{ value: 'avg', label: 'Moyenne' },
				{ value: 'min', label: 'Minimum' },
				{ value: 'max', label: 'Maximum' },
			],
			filterOperators: [
				{ value: 'eq', label: 'Égal à' },
				{ value: 'neq', label: 'Différent de' },
				{ value: 'in', label: 'Dans la liste' },
				{ value: 'contains', label: 'Contient' },
				{ value: 'gte', label: 'Supérieur ou égal' },
				{ value: 'lte', label: 'Inférieur ou égal' },
				{ value: 'between', label: 'Entre' },
			],
			typeOptions: [
				{ value: 'line', label: 'Courbe' },
				{ value: 'bar', label: 'Barres' },
				{ value: 'area', label: 'Aire' },
				{ value: 'pie', label: 'Camembert' },
				{ value: 'table', label: 'Tableau' },
				{ value: 'number', label: 'Nombre' },
			],
		}
	},
	computed: {
		isEditing() {
			return this.chartId !== null
		},
		dataset() {
			return (this.directory.datasets ?? []).find(item => item.id === this.form.dataset_ref) ?? null
		},
		columns() {
			return this.dataset?.columns ?? []
		},
		datasetParameters() {
			return this.dataset?.parameters ?? []
		},
		isAggregateDataset() {
			return this.dataset?.mode === 'aggregate'
		},
		availableTypes() {
			return this.typeOptions.filter(type => !(this.isAggregateDataset && type.value === 'number'))
		},
		availableAggregations() {
			return this.isAggregateDataset
				? [{ value: 'none', label: 'Colonne' }]
				: this.aggregationOptions
		},
		isTemporalDimension() {
			const column = this.columns.find(item => item.name === this.form.dimension)
			return column?.type === 'date' || column?.type === 'datetime'
		},
		canAddMetric() {
			return this.form.metrics.length < 6
				&& this.form.type !== 'number'
				&& this.form.type !== 'pie'
		},
		canPreview() {
			return this.form.dataset_ref !== '' && this.form.metrics.length > 0
		},
		canSubmit() {
			return this.form.title.trim() !== ''
				&& this.form.dataset_ref !== ''
				&& this.form.metrics.length > 0
		},
	},
	async mounted() {
		await this.loadChart()
	},
	methods: {
		async loadChart() {
			this.loadingChart = true
			this.error = ''
			this.testResult = null

			try {
				if (this.chartId === null) {
					this.form = emptyForm()
					const firstDataset = (this.directory.datasets ?? [])[0]
					if (firstDataset) {
						this.form.dataset_ref = firstDataset.id
						this.applyDataset()
					}
					return
				}

				const chart = await this.api.get(`/administrator/api/dataviz/charts/${this.chartId}`)
				const config = chart.config ?? {}
				this.form = {
					title: chart.title ?? '',
					description: chart.description ?? '',
					dataset_ref: chart.dataset_ref ?? '',
					type: config.type ?? 'line',
					dimension: config.dimension ?? null,
					date_granularity: config.date_granularity ?? 'day',
					metrics: (config.metrics ?? []).map(metric => ({
						column: metric.column ?? '*',
						aggregation: metric.aggregation ?? 'count',
						label: metric.label ?? '',
					})),
					filters: (config.filters ?? []).map(filter => ({
						column: filter.column ?? '',
						operator: filter.operator ?? 'eq',
						value: this.filterValueToInput(filter.value),
					})),
					limit: config.limit ?? 100,
					options: {
						stacked: config.options?.stacked === true,
						show_legend: config.options?.show_legend !== false,
					},
					parameters: { ...(config.parameters ?? {}) },
				}
			} catch (error) {
				this.error = 'Impossible de charger le graphique.'
			} finally {
				this.loadingChart = false
			}
		},
		applyDataset() {
			const dataset = this.dataset
			const columns = dataset?.columns ?? []

			if (!dataset || !columns.length) {
				this.form.metrics = []
				return
			}

			if (this.isAggregateDataset && this.form.type === 'number') {
				this.form.type = 'line'
			}

			this.form.dimension = this.firstDimension(columns)
			this.form.date_granularity = 'day'
			this.form.metrics = [this.defaultMetric()]
			this.form.filters = []
			this.form.parameters = this.defaultParameters(dataset)
			this.form.limit = 100
			this.form.options = { stacked: false, show_legend: true }
			this.testResult = null
		},
		firstDimension(columns) {
			const temporal = columns.find(column => column.type === 'date' || column.type === 'datetime')
			return (temporal ?? columns[0])?.name ?? null
		},
		defaultMetric() {
			if (this.isAggregateDataset) {
				return { column: this.columns[0]?.name ?? '', aggregation: 'none', label: '' }
			}

			return { column: '*', aggregation: 'count', label: '' }
		},
		defaultParameters(dataset) {
			const values = {}
			for (const parameter of dataset.parameters ?? []) {
				const value = parameter.default
				if (value === null || value === undefined) continue
				values[parameter.name] = Array.isArray(value) ? value.join(', ') : (typeof value === 'boolean' ? (value ? '1' : '0') : String(value))
			}
			return values
		},
		onTypeChange() {
			if (this.form.type === 'number' || this.form.type === 'pie') {
				this.form.metrics = this.form.metrics.slice(0, 1)
			}

			if (this.form.type === 'number') {
				this.form.dimension = null
			} else if (!this.form.dimension) {
				this.form.dimension = this.firstDimension(this.columns)
			}
		},
		addMetric() {
			if (!this.canAddMetric) return
			this.form.metrics.push(this.defaultMetric())
		},
		removeMetric(index) {
			if (this.form.metrics.length <= 1) return
			this.form.metrics.splice(index, 1)
		},
		metricColumnOptions(metric) {
			if (metric.aggregation === 'count') return [{ name: '*', label: 'Toutes les lignes' }]
			if (metric.aggregation === 'sum' || metric.aggregation === 'avg') {
				return this.columns.filter(column => column.type === 'number')
			}
			return this.columns
		},
		metricColumnChanged(metric) {
			if (metric.aggregation === 'count') {
				metric.column = '*'
				return
			}

			const options = this.metricColumnOptions(metric)
			if (!options.some(option => option.name === metric.column)) {
				metric.column = options[0]?.name ?? ''
			}
		},
		addFilter() {
			if (this.form.filters.length >= 10) return
			this.form.filters.push({ column: this.columns[0]?.name ?? '', operator: 'eq', value: '' })
		},
		removeFilter(index) {
			this.form.filters.splice(index, 1)
		},
		filterPlaceholder(filter) {
			if (filter.operator === 'in') return 'a, b, c'
			if (filter.operator === 'between') return 'min, max'
			return ''
		},
		filterValueToInput(value) {
			return Array.isArray(value) ? value.join(', ') : String(value ?? '')
		},
		filterValue(filter) {
			if (filter.operator === 'in' || filter.operator === 'between') {
				return String(filter.value ?? '').split(',').map(item => item.trim()).filter(Boolean)
			}
			return filter.value
		},
		buildParameters() {
			const values = {}
			for (const parameter of this.datasetParameters) {
				const raw = this.form.parameters[parameter.name]
				if (raw === '' || raw === null || raw === undefined) continue
				if (parameter.type === 'list') {
					values[parameter.name] = String(raw).split(',').map(item => item.trim()).filter(Boolean)
				} else if (parameter.type === 'boolean') {
					values[parameter.name] = raw === '1' || raw === true
				} else if (parameter.type === 'number') {
					values[parameter.name] = Number(raw)
				} else if (parameter.type === 'datetime') {
					values[parameter.name] = String(raw).replace('T', ' ')
				} else {
					values[parameter.name] = raw
				}
			}
			return values
		},
		buildConfig() {
			return {
				type: this.form.type,
				dimension: this.form.type === 'number' ? null : this.form.dimension,
				date_granularity: this.isTemporalDimension ? this.form.date_granularity : null,
				metrics: this.form.metrics.map(metric => ({
					column: metric.aggregation === 'count' ? '*' : metric.column,
					aggregation: metric.aggregation,
					label: metric.label,
				})),
				filters: this.form.filters.map(filter => ({
					column: filter.column,
					operator: filter.operator,
					value: this.filterValue(filter),
				})),
				sort: null,
				limit: Number(this.form.limit) || 100,
				options: {
					stacked: this.form.options.stacked === true,
					show_legend: this.form.options.show_legend !== false,
				},
				parameters: this.buildParameters(),
			}
		},
		async preview() {
			if (!this.canPreview) return
			this.previewing = true
			this.testResult = null
			this.error = ''
			try {
				this.testResult = await this.api.post('/administrator/api/dataviz/charts/preview', {
					data: { dataset_ref: this.form.dataset_ref, config: this.buildConfig() },
				})
			} catch (error) {
				this.testResult = null
				this.error = error?.response?.data?.message || 'L’aperçu a échoué.'
			} finally {
				this.previewing = false
			}
		},
		async save(closeAfter) {
			if (!this.canSubmit) return
			this.saving = true
			this.error = ''
			try {
				const payload = {
					title: this.form.title.trim(),
					description: this.form.description.trim(),
					dataset_ref: this.form.dataset_ref,
					config: this.buildConfig(),
				}
				const url = this.isEditing
					? `/administrator/api/dataviz/charts/${this.chartId}/update`
					: '/administrator/api/dataviz/charts'
				const result = await this.api.post(url, { data: payload }, false)

				this.savedChartId = result.id

				if (closeAfter) {
					this.$emit('saved', result)
					this.$emit('close')
					return
				}

				if (!this.isEditing) {
					this.$router.replace({ name: 'admin-dataviz-chart-edit', params: { chartId: result.id } })
				}

				this.$emit('saved', result)
			} catch (error) {
				this.error = error?.response?.data?.message || 'L’enregistrement a échoué.'
			} finally {
				this.saving = false
			}
		},
		async remove() {
			if (!this.isEditing) return
			const confirmed = await this.askYesNoAsync('Supprimer définitivement ce graphique ?')
			if (!confirmed) return
			this.saving = true
			this.error = ''
			try {
				await this.api.post(`/administrator/api/dataviz/charts/${this.chartId}/delete`, {})
				this.$emit('saved', null)
				this.$emit('close')
			} catch (error) {
				this.error = error?.response?.data?.message || 'La suppression a échoué.'
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
