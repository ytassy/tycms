<template>
	<section class="chart-editor">
		<header class="chart-editor-header d-flex flex-wrap align-items-start gap-2">
			<button type="button" class="btn btn-outline-secondary btn-sm" @click="$emit('close')">
				<i class="fa-solid fa-arrow-left me-1"></i>Liste
			</button>
			<div class="min-width-0 flex-grow-1">
				<h1 class="h5 mb-0 text-truncate">{{ form.title || 'Nouveau graphique' }}</h1>
				<small class="text-body-secondary">
					{{ dataset?.label || 'Aucun dataset' }}<template v-if="dataset"> · {{ typeLabel }}</template>
				</small>
			</div>
			<div class="d-flex flex-wrap gap-2 align-items-center">
				<button v-if="isEditing" type="button" class="btn btn-outline-danger btn-sm"
					:disabled="saving" @click="remove">Supprimer</button>
				<button type="button" class="btn btn-primary btn-sm ctrl-s"
					:disabled="saving || !canSubmit" @click="save(false)">
					<span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
					Enregistrer
				</button>
				<button type="button" class="btn btn-outline-primary btn-sm"
					:disabled="saving || !canSubmit" @click="save(true)">Enregistrer et fermer</button>
			</div>
		</header>

		<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

		<div v-if="loadingChart" class="py-3"><spinner /></div>

		<div v-else ref="workspaceBody" class="chart-editor-workspace"
			:class="{ 'chart-editor-workspace--resizing': resizingSidebar }"
			:style="{ '--chart-sidebar-width': `${sidebarWidth}px` }">
			<chart-sidebar class="chart-editor-sidebar-slot" v-model:active-tab="activeTab"
				:form="form" :directory="directory" :dataset="dataset" :columns="columns"
				:dataset-parameters="datasetParameters" :available-types="availableTypes"
				:available-aggregations="availableAggregations"
				:is-aggregate-dataset="isAggregateDataset" :is-temporal-dimension="isTemporalDimension"
				@apply-dataset="applyDataset" @set-type="setType" />

			<div class="chart-editor-resizer" role="separator" tabindex="0"
				aria-label="Largeur du panneau de gauche" title="Glisser pour agrandir le panneau"
				aria-orientation="vertical" :aria-valuenow="sidebarWidth" aria-valuemin="340"
				:aria-valuemax="sidebarMax"
				@pointerdown="startSidebarResize" @pointermove="moveSidebarResize"
				@pointerup="stopSidebarResize" @pointercancel="stopSidebarResize"
				@keydown="resizeSidebarWithKeyboard" />

			<chart-preview class="chart-editor-preview-slot" :form="form" :dataset="dataset"
				:type-label="typeLabel" :available-types="availableTypes" :test-result="testResult"
				:previewing="previewing" :preview-error="previewError" :can-preview="canPreview"
				:preview-height="previewHeight"
				@set-type="setType" @refresh="runPreview" />
		</div>
	</section>
</template>

<script>
import ChartPreview from './ChartPreview.vue'
import ChartSidebar from './ChartSidebar.vue'

const sidebarWidthStorageKey = 'tycms.admin.dataviz.chartSidebarWidth'

function loadSidebarWidth() {
	try {
		const width = Number(window.localStorage.getItem(sidebarWidthStorageKey))
		return Number.isInteger(width) && width >= 340 && width <= 720 ? width : 420
	} catch (_) {
		return 420
	}
}

function emptyForm() {
	return {
		title: '',
		description: '',
		dataset_ref: '',
		type: 'line',
		dimensions: [],
		date_granularity: 'day',
		metrics: [],
		filters: [],
		limit: 100,
		options: { stacked: false, show_legend: true },
		parameters: {},
		columns: [],
	}
}

export default {
	components: { ChartPreview, ChartSidebar },
	props: {
		directory: { type: Object, required: true },
		chartId: { type: Number, default: null },
	},
	emits: ['saved', 'close'],
	data() {
		const sidebarWidth = loadSidebarWidth()

		return {
			loadingChart: true,
			form: emptyForm(),
			previewing: false,
			saving: false,
			testResult: null,
			error: '',
			previewError: '',
			previewRequestId: 0,
			previewTimer: null,
			suppressPreview: false,
			disposed: false,
			previewHeight: 480,
			activeTab: 'general',
			typeOptions: [
				{ value: 'line', label: 'Courbe', icon: 'fa-solid fa-chart-line' },
				{ value: 'bar', label: 'Barres', icon: 'fa-solid fa-chart-column' },
				{ value: 'area', label: 'Aire', icon: 'fa-solid fa-chart-area' },
				{ value: 'pie', label: 'Camembert', icon: 'fa-solid fa-chart-pie' },
				{ value: 'table', label: 'Tableau', icon: 'fa-solid fa-table' },
				{ value: 'number', label: 'Nombre', icon: 'fa-solid fa-hashtag' },
			],
			sidebarWidth,
			preferredSidebarWidth: sidebarWidth,
			sidebarMax: 720,
			resizingSidebar: false,
			resizeOffset: 0,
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
		isTemporalDimension() {
			return this.form.dimensions.some(name => {
				const column = this.columns.find(item => item.name === name)
				return column?.type === 'date' || column?.type === 'datetime'
			})
		},
		isRawTable() {
			return this.form.type === 'table' && this.form.dimensions.length === 0
		},
		availableTypes() {
			return this.typeOptions.filter(type => !(this.isAggregateDataset && type.value === 'number'))
		},
		availableAggregations() {
			return this.isAggregateDataset
				? [{ value: 'none', label: 'Colonne' }]
				: [
					{ value: 'count', label: 'Nombre de lignes' },
					{ value: 'count_distinct', label: 'Valeurs distinctes' },
					{ value: 'sum', label: 'Somme' },
					{ value: 'avg', label: 'Moyenne' },
					{ value: 'min', label: 'Minimum' },
					{ value: 'max', label: 'Maximum' },
				]
		},
		typeLabel() {
			return this.typeOptions.find(type => type.value === this.form.type)?.label ?? this.form.type
		},
		canPreview() {
			return this.form.dataset_ref !== '' && this.hasDataSelection
		},
		canSubmit() {
			return this.form.title.trim() !== ''
				&& this.form.dataset_ref !== ''
				&& this.hasDataSelection
		},
		hasDataSelection() {
			if (this.isRawTable) return true
			if (this.form.type === 'number') return this.form.metrics.length > 0
			return this.form.dimensions.length > 0 && this.form.metrics.length > 0
		},
		configSignature() {
			return JSON.stringify(this.buildConfig())
		},
	},
	watch: {
		configSignature() {
			this.schedulePreview()
		},
	},
	async mounted() {
		window.addEventListener('resize', this.updateSidebarBounds)
		window.addEventListener('resize', this.updatePreviewHeight)
		this.updatePreviewHeight()
		this.updateSidebarBounds()
		await this.loadChart()
	},
	beforeUnmount() {
		this.disposed = true
		window.removeEventListener('resize', this.updateSidebarBounds)
		window.removeEventListener('resize', this.updatePreviewHeight)
		window.clearTimeout(this.previewTimer)
	},
	methods: {
		async loadChart() {
			this.suppressPreview = true
			this.loadingChart = true
			this.error = ''
			this.previewError = ''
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
					dimensions: Array.isArray(config.dimensions) ? config.dimensions.filter(Boolean) : [],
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
					columns: (config.columns ?? []).map(column => ({
						name: column.name ?? '',
						label: column.label ?? column.name ?? '',
						type: column.type ?? 'string',
						visible: column.visible !== false,
						align: column.align ?? 'left',
						format: column.format ?? 'text',
						decimals: column.decimals ?? 2,
						prefix: column.prefix ?? '',
						suffix: column.suffix ?? '',
						bar: column.bar === true,
						bar_max: column.bar_max ?? null,
						date_format: column.date_format ?? '',
					})),
				}

				// Préparer la configuration des colonnes même hors tableau brut :
				// elle sera prête si l’utilisateur bascule en mode brut.
				if (this.form.columns.length === 0 && this.columns.length) {
					this.form.columns = this.defaultColumns(this.columns)
				}
			} catch (error) {
				this.error = 'Impossible de charger le graphique.'
			} finally {
				this.loadingChart = false
				this.suppressPreview = false
				this.$nextTick(() => this.schedulePreview())
			}
		},
		applyDataset() {
			const dataset = this.dataset
			const columns = dataset?.columns ?? []

			if (!dataset || !columns.length) {
				this.form.metrics = []
				this.form.dimensions = []
				return
			}

			if (this.isAggregateDataset && this.form.type === 'number') {
				this.form.type = 'line'
			}

			const initialDimension = this.firstDimension(columns)
			this.form.dimensions = initialDimension ? [initialDimension] : []
			this.form.date_granularity = 'day'
			this.form.metrics = [this.defaultMetric()]
			this.form.filters = []
			this.form.parameters = this.defaultParameters(dataset)
			this.form.limit = 100
			this.form.options = { stacked: false, show_legend: true }
			this.form.columns = this.defaultColumns(columns)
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
		defaultColumns(columns) {
			return columns.map(column => ({
				name: column.name,
				label: column.label,
				type: column.type,
				visible: true,
				align: column.type === 'number' ? 'right' : 'left',
				format: column.type === 'number' ? 'number' : (['date', 'datetime'].includes(column.type) ? 'date' : 'text'),
				decimals: 2,
				prefix: '',
				suffix: '',
				bar: false,
				bar_max: null,
				date_format: column.type === 'datetime' ? 'DD/MM/YYYY HH:mm' : 'DD/MM/YYYY',
			}))
		},
		defaultParameters(dataset) {
			const values = {}
			for (const parameter of dataset.parameters ?? []) {
				const value = parameter.default
				if (value === null || value === undefined) continue
				values[parameter.name] = Array.isArray(value)
					? value.join(', ')
					: (typeof value === 'boolean' ? (value ? '1' : '0') : String(value))
			}
			return values
		},
		setType(value) {
			if (this.form.type === value) return
			this.form.type = value
			this.onTypeChange()
		},
		onTypeChange() {
			if (this.form.type === 'number' || this.form.type === 'pie') {
				this.form.metrics = this.form.metrics.slice(0, 1)
			}

			if (this.form.type === 'number') {
				this.form.dimensions = []
			} else if (!this.form.dimensions.length) {
				const first = this.firstDimension(this.columns)
				this.form.dimensions = first ? [first] : []
			}

			// Un tableau brut n’a pas de métrique : en sortir en ajoute une.
			if (this.form.metrics.length === 0) {
				this.form.metrics = [this.defaultMetric()]
			}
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
			// Les dimensions sont retirées pour un nombre ou un tableau brut.
			const dimensions = this.isRawTable || this.form.type === 'number'
				? []
				: this.form.dimensions.filter(Boolean)

			return {
				type: this.form.type,
				dimensions,
				date_granularity: dimensions.length && this.isTemporalDimension ? this.form.date_granularity : null,
				metrics: this.isRawTable ? [] : this.form.metrics.map(metric => ({
					column: metric.aggregation === 'count' ? '*' : metric.column,
					aggregation: metric.aggregation,
					label: metric.label,
				})),
				filters: this.form.filters.map(filter => ({
					column: filter.column,
					operator: filter.operator,
					value: this.filterValue(filter),
				})),
				limit: Number(this.form.limit) || 100,
				options: {
					stacked: this.form.options.stacked === true,
					show_legend: this.form.options.show_legend !== false,
				},
				parameters: this.buildParameters(),
				columns: this.isRawTable ? (this.form.columns ?? []).map(column => ({
					name: column.name,
					label: column.label,
					type: column.type,
					visible: column.visible !== false,
					align: column.align === 'right' ? 'right' : 'left',
					format: column.format,
					decimals: Number(column.decimals ?? 2),
					prefix: column.prefix ?? '',
					suffix: column.suffix ?? '',
					bar: column.bar === true,
					bar_max: column.bar_max ?? null,
					date_format: column.date_format ?? '',
				})) : [],
			}
		},
		schedulePreview() {
			window.clearTimeout(this.previewTimer)
			if (this.suppressPreview || !this.canPreview) return
			this.previewTimer = window.setTimeout(() => this.runPreview(), 700)
		},
		async runPreview() {
			if (!this.canPreview || this.loadingChart) return

			const requestId = ++this.previewRequestId
			this.previewing = true
			this.previewError = ''

			try {
				const result = await this.api.post('/administrator/api/dataviz/charts/preview', {
					data: { dataset_ref: this.form.dataset_ref, config: this.buildConfig() },
				}, false, { silent: true })

				if (this.disposed || requestId !== this.previewRequestId) return
				this.testResult = result
			} catch (error) {
				if (this.disposed || requestId !== this.previewRequestId) return
				this.testResult = null
				this.previewError = error?.response?.data?.message || error?.message || 'L’aperçu a échoué.'
			} finally {
				if (!this.disposed && requestId === this.previewRequestId) this.previewing = false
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

				this.$emit('saved', result)

				if (closeAfter) {
					this.$emit('close')
					return
				}

				if (!this.isEditing) {
					this.$router.replace({ name: 'admin-dataviz-chart-edit', params: { chartId: result.id } })
				}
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
		updateSidebarBounds() {
			const width = this.$refs.workspaceBody?.clientWidth ?? 0
			if (width <= 900) return
			this.sidebarMax = Math.max(340, Math.min(720, width - 360))
			this.sidebarWidth = Math.min(this.preferredSidebarWidth, this.sidebarMax)
		},
		saveSidebarWidth() {
			try {
				window.localStorage.setItem(sidebarWidthStorageKey, String(this.preferredSidebarWidth))
			} catch (_) {
				// La largeur reste utilisable pendant cette session.
			}
		},
		startSidebarResize(event) {
			if (event.button !== 0) return
			this.updateSidebarBounds()
			this.resizeOffset = event.clientX - this.$refs.workspaceBody.getBoundingClientRect().left - this.sidebarWidth
			this.resizingSidebar = true
			event.currentTarget.setPointerCapture(event.pointerId)
			event.preventDefault()
		},
		moveSidebarResize(event) {
			if (!this.resizingSidebar) return
			const width = event.clientX - this.$refs.workspaceBody.getBoundingClientRect().left - this.resizeOffset
			this.sidebarWidth = Math.max(340, Math.min(this.sidebarMax, Math.round(width)))
			this.preferredSidebarWidth = this.sidebarWidth
		},
		stopSidebarResize(event) {
			if (this.resizingSidebar) this.saveSidebarWidth()
			this.resizingSidebar = false
			if (event.currentTarget.hasPointerCapture(event.pointerId)) {
				event.currentTarget.releasePointerCapture(event.pointerId)
			}
		},
		resizeSidebarWithKeyboard(event) {
			const steps = { ArrowLeft: -20, ArrowRight: 20 }
			if (!(event.key in steps) && event.key !== 'Home' && event.key !== 'End') return
			event.preventDefault()
			this.updateSidebarBounds()
			const width = event.key === 'Home'
				? 340
				: event.key === 'End'
					? this.sidebarMax
					: this.sidebarWidth + steps[event.key]
			this.sidebarWidth = Math.max(340, Math.min(this.sidebarMax, width))
			this.preferredSidebarWidth = this.sidebarWidth
			this.saveSidebarWidth()
		},
		updatePreviewHeight() {
			this.previewHeight = Math.max(300, Math.min(720, window.innerHeight - 330))
		},
	},
}
</script>

<style scoped>
.chart-editor-header {
	padding-bottom: .75rem;
	border-bottom: 1px solid var(--bs-border-color, #d9e0e8);
	margin-bottom: 1rem;
}

.chart-editor-workspace {
	display: grid;
	grid-template-columns: min(var(--chart-sidebar-width, 420px), calc(100% - 360px)) 12px minmax(0, 1fr);
	min-height: calc(100vh - 190px);
	overflow: hidden;
	background: var(--bs-body-bg, #fff);
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .65rem;
}

.chart-editor-workspace--resizing {
	cursor: col-resize;
	user-select: none;
}

.chart-editor-resizer {
	position: relative;
	background: var(--bs-tertiary-bg, #e9eef5);
	cursor: col-resize;
	touch-action: none;
}

.chart-editor-resizer::after {
	position: absolute;
	top: 50%;
	left: 50%;
	width: 3px;
	height: 48px;
	border-radius: 2px;
	background: var(--bs-secondary-color, #9ba9ba);
	content: '';
	transform: translate(-50%, -50%);
}

.chart-editor-resizer:hover,
.chart-editor-resizer:focus-visible {
	background: var(--bs-primary-bg-subtle, #dceafc);
}

.chart-editor-resizer:focus-visible {
	outline: 2px solid var(--bs-primary, #0d6efd);
	outline-offset: -2px;
}

@media (max-width: 900px) {
	.chart-editor-workspace {
		grid-template-columns: 1fr;
	}

	.chart-editor-resizer {
		display: none;
	}

	.chart-editor-sidebar-slot {
		border-bottom: 1px solid var(--bs-border-color, #d9e0e8);
	}

	.chart-editor-preview-slot {
		min-height: 420px;
	}
}
</style>
