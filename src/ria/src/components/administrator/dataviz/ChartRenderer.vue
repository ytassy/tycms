<template>
	<div>
		<div v-if="!rows.length" class="text-body-secondary py-3">Aucune donnée à afficher.</div>

		<div v-else-if="type === 'number'" class="text-center py-4">
			<div class="display-4 fw-bold">{{ formattedNumber(metricColumns[0]?.key) }}</div>
			<div class="text-body-secondary">{{ metricColumns[0]?.label }}</div>
		</div>

		<div v-else-if="type === 'table' && isRawTable" key="raw-table" class="chart-raw-table">
			<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
				<input v-model="rawSearch" type="search" class="form-control form-control-sm chart-raw-search"
					placeholder="Filtrer les lignes…" aria-label="Filtrer les lignes du tableau">
				<select v-model.number="rawPerPage" class="form-select form-select-sm chart-raw-page-size"
					aria-label="Lignes par page">
					<option :value="20">20 / page</option>
					<option :value="50">50 / page</option>
					<option :value="100">100 / page</option>
				</select>
				<span class="small text-body-secondary ms-auto">
					{{ rawRangeStart }}–{{ rawRangeEnd }} / {{ filteredRawRows.length }}
				</span>
			</div>

			<div class="table-responsive" style="max-height: 60vh;">
				<table class="table table-sm table-bordered align-middle mb-0">
					<thead>
						<tr>
							<th v-for="column in rawColumns" :key="column.key"
								:class="column.align === 'right' ? 'text-end' : ''">{{ column.label }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="(row, index) in pagedRawRows" :key="index">
							<td v-for="column in rawColumns" :key="column.key"
								:class="column.align === 'right' ? 'text-end' : ''">
								<span v-if="column.bar" class="chart-table-cell"
									:class="{ 'chart-table-cell--right': column.align === 'right' }">
									<span class="chart-table-cell__value">{{ formatValue(row[column.key], column) }}</span>
									<span class="chart-table-cell__bar" aria-hidden="true">
										<span :style="{ width: barWidth(row[column.key], column) + '%' }" />
									</span>
								</span>
								<span v-else>{{ formatValue(row[column.key], column) }}</span>
							</td>
						</tr>
						<tr v-if="!pagedRawRows.length">
							<td :colspan="rawColumns.length" class="text-body-secondary">Aucune ligne.</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div v-if="rawPageCount > 1" class="d-flex justify-content-end align-items-center gap-2 mt-2">
				<button type="button" class="btn btn-sm btn-outline-secondary"
					:disabled="rawPage <= 1" @click="rawPage--">Précédent</button>
				<span class="small">Page {{ rawPage }} / {{ rawPageCount }}</span>
				<button type="button" class="btn btn-sm btn-outline-secondary"
					:disabled="rawPage >= rawPageCount" @click="rawPage++">Suivant</button>
			</div>
		</div>

		<div v-else-if="type === 'table'" key="grouped-table" class="table-responsive">
			<table class="table table-sm table-bordered align-middle mb-0">
				<thead>
					<tr>
						<th v-for="column in columns" :key="column.key">{{ column.label }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="(row, index) in rows" :key="index">
						<td v-for="column in columns" :key="column.key">{{ displayValue(row[column.key]) }}</td>
					</tr>
				</tbody>
			</table>
		</div>

		<div v-else key="echarts" ref="canvas" :style="{ height: height + 'px', width: '100%' }" />
	</div>
</template>

<script>
import moment from 'moment'

export default {
	props: {
		type: { type: String, default: 'line' },
		columns: { type: Array, default: () => [] },
		rows: { type: Array, default: () => [] },
		options: { type: Object, default: () => ({}) },
		height: { type: Number, default: 360 },
	},
	data() {
		return {
			chart: null,
			renderVersion: 0,
			sizeRetry: 0,
			rawSearch: '',
			rawPage: 1,
			rawPerPage: 20,
		}
	},
	computed: {
		dimensionColumns() {
			return this.columns.filter(column => column.role === 'dimension')
		},
		metricColumns() {
			return this.columns.filter(column => column.role === 'metric')
		},
		rawColumns() {
			return this.columns.filter(column => column.role === 'column')
		},
		isRawTable() {
			return this.type === 'table' && this.rawColumns.length > 0
		},
		needsEcharts() {
			return ['line', 'bar', 'area', 'pie'].includes(this.type)
		},
		filteredRawRows() {
			const query = this.rawSearch.trim().toLowerCase()
			if (query === '') return this.rows

			return this.rows.filter(row => this.rawColumns.some(column =>
				String(row[column.key] ?? '').toLowerCase().includes(query)))
		},
		pagedRawRows() {
			const start = (this.rawPage - 1) * this.rawPerPage
			return this.filteredRawRows.slice(start, start + this.rawPerPage)
		},
		rawPageCount() {
			return Math.max(1, Math.ceil(this.filteredRawRows.length / this.rawPerPage))
		},
		rawRangeStart() {
			return this.filteredRawRows.length === 0 ? 0 : (this.rawPage - 1) * this.rawPerPage + 1
		},
		rawRangeEnd() {
			if (this.filteredRawRows.length === 0) return 0
			return Math.min(this.filteredRawRows.length, this.rawRangeStart + this.pagedRawRows.length - 1)
		},
	},
	watch: {
		type() { this.scheduleRender() },
		rows() {
			if (this.rawPage > this.rawPageCount) this.rawPage = this.rawPageCount
			this.scheduleRender()
		},
		columns() { this.scheduleRender() },
		options() { this.scheduleRender() },
		rawSearch() { this.rawPage = 1 },
		rawPerPage() { this.rawPage = 1 },
	},
	mounted() {
		window.addEventListener('resize', this.resize)
		this.scheduleRender()
	},
	beforeUnmount() {
		window.removeEventListener('resize', this.resize)
		this.chart?.dispose()
		this.chart = null
	},
	methods: {
		scheduleRender() {
			this.$nextTick(() => this.renderChart())
		},
		async renderChart() {
			if (!this.needsEcharts || !this.rows.length || !this.$refs.canvas) {
				if (this.chart && !this.chart.isDisposed()) this.chart.dispose()
				this.chart = null
				return
			}

			const echarts = await import('echarts')

			if (!this.$refs.canvas) return

			// Une cellule de largeur nulle (panneau en cours de mise en page)
			// ne doit pas initialiser un graphique dans un conteneur vide.
			if (this.$refs.canvas.clientWidth === 0 || this.$refs.canvas.clientHeight === 0) {
				if (this.sizeRetry < 3) {
					this.sizeRetry += 1
					window.setTimeout(() => this.renderChart(), 120)
				}
				return
			}

			this.sizeRetry = 0
			if (this.chart === null || this.chart.isDisposed()) this.chart = echarts.init(this.$refs.canvas)

			this.chart.setOption(this.buildOption(), true)
		},
		buildOption() {
			const dimensions = this.dimensionColumns
			const metrics = this.metricColumns

			if (this.type === 'pie') {
				return this.buildPieOption(dimensions, metrics)
			}

			return this.buildCartesianOption(dimensions, metrics)
		},
		buildPieOption(dimensions, metrics) {
			const metric = metrics[0]

			// Plusieurs dimensions : anneaux imbriqués, un clic entre dans une
			// branche et le clic central revient à la racine.
			if (dimensions.length > 1) {
				return {
					tooltip: { trigger: 'item' },
					series: [{
						type: 'sunburst',
						data: this.buildSunburstData(dimensions, metric),
						radius: ['6%', '92%'],
						nodeClick: 'rootToNode',
						emphasis: { focus: 'ancestor' },
						label: { rotate: 'radial', minAngle: 4, overflow: 'truncate' },
						itemStyle: { borderColor: '#fff', borderWidth: 1 },
						levels: this.sunburstLevels(dimensions.length),
					}],
				}
			}

			return {
				tooltip: { trigger: 'item' },
				legend: { show: this.options.show_legend !== false, type: 'scroll' },
				series: [{
					type: 'pie',
					radius: ['35%', '70%'],
					data: this.rows.map(row => ({
						name: this.dimensionValue(row, dimensions[0]?.key),
						value: this.toNumber(row[metric?.key]),
					})),
				}],
			}
		},
		buildCartesianOption(dimensions, metrics) {
			const categories = this.categoryList(dimensions[0]?.key)

			return {
				tooltip: { trigger: 'axis' },
				legend: { show: this.options.show_legend !== false, type: 'scroll' },
				grid: { left: 16, right: 24, top: 48, bottom: 24, containLabel: true },
				xAxis: {
					type: 'category',
					data: categories,
					axisLabel: { rotate: categories.length > 8 ? 30 : 0 },
				},
				yAxis: { type: 'value' },
				series: this.buildCartesianSeries(dimensions, metrics, categories),
			}
		},
		/**
		 * Une série par métrique quand il n’y a qu’un niveau ; sinon une série
		 * par combinaison des niveaux suivants, croisée avec les métriques.
		 */
		buildCartesianSeries(dimensions, metrics, categories) {
			const seriesType = this.type === 'bar' ? 'bar' : 'line'
			const common = {
				type: seriesType,
				stack: this.options.stacked ? 'total' : undefined,
				...(this.type === 'area' ? { areaStyle: {} } : {}),
				emphasis: { focus: 'series' },
			}

			if (dimensions.length <= 1) {
				const rowsByCategory = new Map()

				for (const row of this.rows) {
					const category = this.dimensionValue(row, dimensions[0]?.key)
					if (!rowsByCategory.has(category)) rowsByCategory.set(category, row)
				}

				return metrics.map(metric => ({
					...common,
					name: metric.label,
					data: categories.map(category => this.toNumber(rowsByCategory.get(category)?.[metric.key])),
				}))
			}

			const combos = []
			const comboIndex = new Map()

			for (const row of this.rows) {
				const key = dimensions.slice(1)
					.map(dimension => JSON.stringify(row[dimension.key] ?? null))
					.join('|')

				let combo = comboIndex.get(key)
				if (!combo) {
					combo = {
						label: dimensions.slice(1)
							.map(dimension => this.dimensionValue(row, dimension.key))
							.join(' · '),
						rows: new Map(),
					}
					comboIndex.set(key, combo)
					combos.push(combo)
				}

				combo.rows.set(this.dimensionValue(row, dimensions[0].key), row)
			}

			const series = []

			for (const combo of combos) {
				for (const metric of metrics) {
					series.push({
						...common,
						name: metrics.length === 1 ? combo.label : `${metric.label} · ${combo.label}`,
						data: categories.map(category => {
							const row = combo.rows.get(category)
							return row ? this.toNumber(row[metric.key]) : null
						}),
					})
				}
			}

			return series
		},
		categoryList(key) {
			const categories = []
			const seen = new Set()

			for (const row of this.rows) {
				const value = this.dimensionValue(row, key)
				if (seen.has(value)) continue

				seen.add(value)
				categories.push(value)
			}

			return categories
		},
		buildSunburstData(dimensions, metric) {
			const root = { name: 'Racine', children: [] }

			for (const row of this.rows) {
				let node = root

				for (const dimension of dimensions) {
					const name = this.dimensionValue(row, dimension.key)
					let child = node.children.find(item => item.name === name)

					if (!child) {
						child = { name, children: [] }
						node.children.push(child)
					}

					node = child
				}

				node.value = (node.value ?? 0) + (this.toNumber(row[metric?.key]) ?? 0)
			}

			return this.finalizeSunburstNodes(root.children)
		},
		/** Somme les enfants pour donner à chaque anneau une valeur cohérente. */
		finalizeSunburstNodes(nodes) {
			return nodes.map(node => {
				if (node.children.length) {
					node.children = this.finalizeSunburstNodes(node.children)
					node.value = node.children.reduce((total, child) => total + (child.value ?? 0), 0)
					return node
				}

				return { name: node.name, value: node.value ?? 0 }
			})
		},
		sunburstLevels(count) {
			const start = 6
			const end = 92
			const step = (end - start) / count
			const levels = [{}]

			for (let index = 0; index < count; index += 1) {
				levels.push({
					r0: `${Math.round(start + step * index)}%`,
					r: `${Math.round(start + step * (index + 1))}%`,
					label: { rotate: index === 0 ? 0 : 'radial' },
				})
			}

			return levels
		},
		dimensionValue(row, key) {
			const value = key ? row[key] : null
			return value === null || value === undefined || value === '' ? '—' : String(value)
		},
		formatValue(value, column) {
			if (value === null || value === undefined || value === '') return '—'

			const format = column?.format ?? 'text'

			if (format === 'date') return this.formatDate(value, column?.date_format)
			if (format === 'text') return String(value)

			const number = Number(value)
			if (!Number.isFinite(number)) return String(value)

			let formatted

			if (format === 'scientific') {
				formatted = number.toExponential(this.clampDecimals(column?.decimals))
			} else if (format === 'duration') {
				formatted = this.formatDuration(number)
			} else {
				const decimals = this.clampDecimals(column?.decimals)
				formatted = new Intl.NumberFormat('fr-FR', {
					minimumFractionDigits: decimals,
					maximumFractionDigits: decimals,
				}).format(number)

				if (format === 'percent') formatted += ' %'
			}

			return `${column?.prefix ?? ''}${formatted}${column?.suffix ?? ''}`
		},
		formatDate(value, format) {
			const parsed = moment(value)
			return parsed.isValid() ? parsed.format(format || 'DD/MM/YYYY') : String(value)
		},
		formatDuration(seconds) {
			const total = Math.max(0, Math.round(seconds))
			const hours = Math.floor(total / 3600)
			const minutes = Math.floor((total % 3600) / 60)
			const remaining = total % 60
			const parts = []

			if (hours > 0) parts.push(hours + ' h')
			if (minutes > 0) parts.push(minutes + ' min')
			if (remaining > 0 || parts.length === 0) parts.push(remaining + ' s')

			return parts.join(' ')
		},
		clampDecimals(value) {
			const decimals = Number(value)
			return Number.isInteger(decimals) ? Math.max(0, Math.min(6, decimals)) : 2
		},
		barWidth(value, column) {
			const number = Number(value)
			if (!Number.isFinite(number)) return 0
			const max = this.barMax(column)
			return Math.max(0, Math.min(100, (number / max) * 100))
		},
		barMax(column) {
			const configured = Number(column?.bar_max)
			if (Number.isFinite(configured) && configured > 0) return configured
			if (column?.format === 'percent') return 100

			let max = 0
			for (const row of this.rows) {
				const value = Number(row[column.key])
				if (Number.isFinite(value) && value > max) max = value
			}

			return max > 0 ? max : 1
		},
		toNumber(value) {
			const number = Number(value)
			return Number.isFinite(number) ? number : null
		},
		formattedNumber(key) {
			if (!key) return '—'
			const value = this.rows[0]?.[key]
			const number = Number(value)
			return Number.isFinite(number)
				? new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 }).format(number)
				: String(value ?? '—')
		},
		displayValue(value) {
			return value === null || value === undefined || value === '' ? '—' : value
		},
		resize() {
			if (!this.chart || this.chart.isDisposed()) return
			try {
				this.chart.resize()
			} catch (_) {
				// Le conteneur peut être momentanément masqué pendant un rendu.
			}
		},
	},
}
</script>

<style scoped>
.chart-raw-search {
	max-width: 280px;
}

.chart-raw-page-size {
	width: auto;
}

.chart-table-cell {
	display: inline-flex;
	align-items: center;
	gap: .5rem;
	width: 100%;
	min-width: 120px;
}

.chart-table-cell--right {
	flex-direction: row-reverse;
}

.chart-table-cell__value {
	flex: none;
	font-variant-numeric: tabular-nums;
}

.chart-table-cell__bar {
	flex: 1;
	min-width: 40px;
	height: 6px;
	border-radius: 999px;
	background: var(--bs-tertiary-bg, #e9ecef);
	overflow: hidden;
}

.chart-table-cell__bar > span {
	display: block;
	height: 100%;
	border-radius: inherit;
	background: var(--bs-primary, #0d6efd);
}
</style>
