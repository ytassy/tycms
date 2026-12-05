<template>
	<div class="dataviz-dashboard">
		<div v-if="!can_view" class="alert alert-warning mb-0" role="alert">
			{{ message || 'Ce tableau de bord n’est pas disponible.' }}
		</div>

		<template v-else>
			<header v-if="title" class="dataviz-dashboard__header">
				<h2 class="h4 mb-1">{{ title }}</h2>
			</header>

			<div class="dataviz-dashboard__toolbar">
				<nav class="nav nav-pills" aria-label="Onglets du tableau de bord">
					<button v-for="tab in tabs" :key="tab.id" type="button" class="nav-link"
						:class="{ active: activeTab === tab.id }" @click="activeTab = tab.id">
						{{ tab.title }}
					</button>
				</nav>

				<span v-if="loading" class="spinner-border spinner-border-sm text-primary ms-auto"
					role="status" aria-label="Actualisation" />
			</div>

			<div v-if="error" class="alert alert-warning" role="alert">{{ error }}</div>

			<div v-if="parameters.length" class="dataviz-dashboard__parameters">
				<div v-for="parameter in parameters" :key="parameter.name" class="dataviz-dashboard__parameter">
					<label class="form-label">{{ parameter.label || parameter.name }}</label>
					<select v-if="parameter.type === 'boolean'" v-model="valuesLocal[parameter.name]"
						class="form-select form-select-sm" :disabled="!refresh_enabled" @change="scheduleRefresh">
						<option value="">Non renseigné</option>
						<option value="1">Oui</option>
						<option value="0">Non</option>
					</select>
					<select v-else-if="parameter.type === 'select'" v-model="valuesLocal[parameter.name]"
						class="form-select form-select-sm" :disabled="!refresh_enabled" @change="scheduleRefresh">
						<option value="">Non renseigné</option>
						<option v-for="choice in parameter.choices ?? []" :key="choice.value"
							:value="choice.value">{{ choice.label }}</option>
					</select>
					<input v-else-if="parameter.type === 'date'" v-model="valuesLocal[parameter.name]"
						type="date" class="form-control form-control-sm" :disabled="!refresh_enabled"
						@change="scheduleRefresh">
					<input v-else-if="parameter.type === 'datetime'" v-model="valuesLocal[parameter.name]"
						type="datetime-local" class="form-control form-control-sm" :disabled="!refresh_enabled"
						@change="scheduleRefresh">
					<input v-else-if="parameter.type === 'number'" v-model="valuesLocal[parameter.name]"
						type="number" step="any" class="form-control form-control-sm" :disabled="!refresh_enabled"
						@change="scheduleRefresh">
					<input v-else v-model="valuesLocal[parameter.name]" class="form-control form-control-sm"
						:disabled="!refresh_enabled" @change="scheduleRefresh">
				</div>
			</div>

			<div v-if="!activeWidgets.length" class="dataviz-dashboard__empty">
				Aucun widget sur cet onglet.
			</div>

			<div v-else class="dataviz-dashboard__grid">
				<article v-for="widget in activeWidgets" :key="widget.id" class="dataviz-dashboard__widget"
					:style="{ gridColumn: 'span ' + clampedWidth(widget.width) }">
					<h3 class="h6 mb-2 text-truncate">{{ widget.title }}</h3>
					<div v-if="widget.error" class="alert alert-warning py-2 mb-0">{{ widget.error }}</div>
					<chart-renderer v-else :type="widget.type" :columns="widget.columns" :rows="widget.rows"
						:options="widget.options ?? {}" :height="280" />
				</article>
			</div>
		</template>
	</div>
</template>

<script>
import ChartRenderer from '../administrator/dataviz/ChartRenderer.vue'

export default {
	components: { ChartRenderer },
	props: {
		can_view: { type: Boolean, default: false },
		message: { type: String, default: '' },
		dashboard_id: { type: Number, default: 0 },
		title: { type: String, default: '' },
		config: { type: Object, default: () => ({ tabs: [], parameters: [], widgets: [] }) },
		values: { type: Object, default: () => ({}) },
		widgets: { type: Array, default: () => [] },
		token: { type: String, default: '' },
		refresh_enabled: { type: Boolean, default: false },
	},
	data() {
		return {
			activeTab: '',
			tabs: [],
			parameters: [],
			valuesLocal: {},
			widgetsData: [],
			loading: false,
			error: '',
			refreshTimer: null,
			requestId: 0,
		}
	},
	computed: {
		activeWidgets() {
			return this.widgetsData.filter(widget => widget.tab_id === this.activeTab)
		},
	},
	watch: {
		config: {
			immediate: true,
			deep: true,
			handler(config) {
				this.tabs = config?.tabs ?? []
				this.parameters = config?.parameters ?? []

				if (!this.tabs.some(tab => tab.id === this.activeTab)) {
					this.activeTab = this.tabs[0]?.id ?? ''
				}
			},
		},
	},
	created() {
		this.widgetsData = Array.isArray(this.widgets) ? this.widgets : []
		this.tabs = this.config?.tabs ?? []
		this.parameters = this.config?.parameters ?? []
		this.valuesLocal = this.toInputValues(this.values ?? {})
		this.activeTab = this.tabs[0]?.id ?? ''
	},
	beforeUnmount() {
		window.clearTimeout(this.refreshTimer)
	},
	methods: {
		clampedWidth(width) {
			const value = Number(width)
			return Number.isFinite(value) ? Math.max(1, Math.min(12, Math.round(value))) : 6
		},
		toInputValues(values) {
			const mapped = {}

			for (const parameter of this.parameters) {
				if (!(parameter.name in values)) {
					mapped[parameter.name] = ''
					continue
				}

				const value = values[parameter.name]

				if (parameter.type === 'boolean') {
					mapped[parameter.name] = value === true || value === 1 || value === '1'
						? '1'
						: (value === false || value === 0 || value === '0' ? '0' : '')
				} else if (parameter.type === 'list' && Array.isArray(value)) {
					mapped[parameter.name] = value.join(', ')
				} else if (parameter.type === 'datetime') {
					mapped[parameter.name] = String(value).replace(' ', 'T').slice(0, 16)
				} else {
					mapped[parameter.name] = value
				}
			}

			return mapped
		},
		buildValues() {
			const values = {}

			for (const parameter of this.parameters) {
				const raw = this.valuesLocal[parameter.name]

				if (raw === '' || raw === null || raw === undefined) {
					// Effacement explicite : le serveur ne doit pas réappliquer le défaut.
					values[parameter.name] = ''
					continue
				}

				if (parameter.type === 'list') {
					values[parameter.name] = String(raw).split(',').map(item => item.trim()).filter(Boolean)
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
		scheduleRefresh() {
			if (!this.refresh_enabled || this.token === '') return
			window.clearTimeout(this.refreshTimer)
			this.refreshTimer = window.setTimeout(() => this.refresh(), 500)
		},
		async refresh() {
			if (!this.refresh_enabled || this.token === '') return

			const requestId = ++this.requestId
			this.loading = true
			this.error = ''

			try {
				const result = await this.api.post('/dataviz/api/dashboard', {
					data: { token: this.token, values: this.buildValues() },
				}, false, { silent: true })

				if (requestId !== this.requestId) return

				if (result.config) {
					this.tabs = result.config.tabs ?? this.tabs
					this.parameters = result.config.parameters ?? this.parameters
				}

				this.widgetsData = result.widgets ?? []
				this.valuesLocal = this.toInputValues(result.values ?? {})
			} catch (error) {
				if (requestId !== this.requestId) return
				this.error = error?.response?.data?.message || 'Le tableau de bord n’a pas pu être actualisé.'
			} finally {
				if (requestId === this.requestId) this.loading = false
			}
		},
	},
}
</script>

<style scoped>
.dataviz-dashboard__toolbar {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: .5rem;
	margin-bottom: 1rem;
}

.dataviz-dashboard__toolbar .nav-link {
	padding: .3rem .7rem;
	font-size: .92rem;
}

.dataviz-dashboard__parameters {
	display: flex;
	flex-wrap: wrap;
	gap: .75rem;
	margin-bottom: 1rem;
	padding: .75rem;
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .65rem;
	background: var(--bs-body-bg, #fff);
}

.dataviz-dashboard__parameter {
	min-width: 150px;
}

.dataviz-dashboard__parameter .form-label {
	font-size: .8rem;
	margin-bottom: .2rem;
}

.dataviz-dashboard__grid {
	display: grid;
	grid-template-columns: repeat(12, minmax(0, 1fr));
	gap: 1rem;
	align-items: start;
}

.dataviz-dashboard__widget {
	min-width: 0;
	padding: 1rem;
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .65rem;
	background: var(--bs-body-bg, #fff);
}

.dataviz-dashboard__empty {
	padding: 2rem;
	color: var(--bs-secondary-color, #6c757d);
	text-align: center;
}

@media (max-width: 900px) {
	.dataviz-dashboard__widget {
		grid-column: span 12 !important;
	}
}
</style>
