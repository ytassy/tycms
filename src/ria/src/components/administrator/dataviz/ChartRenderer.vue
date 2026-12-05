<template>
	<div>
		<div v-if="!rows.length" class="text-body-secondary py-3">Aucune donnée à afficher.</div>

		<div v-else-if="type === 'number'" class="text-center py-4">
			<div class="display-4 fw-bold">{{ formattedNumber(metricColumns[0]?.key) }}</div>
			<div class="text-body-secondary">{{ metricColumns[0]?.label }}</div>
		</div>

		<div v-else-if="type === 'table'" class="table-responsive">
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

		<div v-else ref="canvas" :style="{ height: height + 'px', width: '100%' }" />
	</div>
</template>

<script>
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
		}
	},
	computed: {
		metricColumns() {
			return this.columns.filter(column => column.role === 'metric')
		},
		needsEcharts() {
			return ['line', 'bar', 'area', 'pie'].includes(this.type)
		},
	},
	watch: {
		type() { this.scheduleRender() },
		rows() { this.scheduleRender() },
		columns() { this.scheduleRender() },
		options() { this.scheduleRender() },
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
				this.chart?.dispose()
				this.chart = null
				return
			}

			const echarts = await import('echarts')

			if (!this.$refs.canvas) return
			if (this.chart === null) this.chart = echarts.init(this.$refs.canvas)

			this.chart.setOption(this.buildOption(), true)
		},
		buildOption() {
			const metrics = this.metricColumns
			const categories = this.rows.map(row => String(row.dimension ?? ''))

			if (this.type === 'pie') {
				return {
					tooltip: { trigger: 'item' },
					legend: { show: this.options.show_legend !== false, type: 'scroll' },
					series: [{
						type: 'pie',
						radius: ['35%', '70%'],
						data: this.rows.map(row => ({
							name: String(row.dimension ?? ''),
							value: this.toNumber(row[metrics[0]?.key]),
						})),
					}],
				}
			}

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
				series: metrics.map(metric => ({
					name: metric.label,
					type: this.type === 'bar' ? 'bar' : 'line',
					stack: this.options.stacked ? 'total' : undefined,
					...(this.type === 'area' ? { areaStyle: {} } : {}),
					emphasis: { focus: 'series' },
					data: this.rows.map(row => this.toNumber(row[metric.key])),
				})),
			}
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
			this.chart?.resize()
		},
	},
}
</script>
