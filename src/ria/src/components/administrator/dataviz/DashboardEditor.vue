<template>
	<section class="dashboard-editor">
		<header class="dashboard-editor-header d-flex flex-wrap align-items-start gap-2">
			<button type="button" class="btn btn-outline-secondary btn-sm" @click="$emit('close')">
				<i class="fa-solid fa-arrow-left me-1"></i>Liste
			</button>
			<div class="min-width-0 flex-grow-1">
				<h1 class="h5 mb-0 text-truncate">{{ form.title || 'Nouveau dashboard' }}</h1>
				<small class="text-body-secondary">
					{{ form.tabs.length }} onglet(s) · {{ form.widgets.length }} widget(s)
					<template v-if="form.required_role_id">
						· rôle requis
					</template>
					<template v-if="form.required_role_id === null || form.required_role_id === 1">
						· <span class="text-danger fw-semibold">public si publié</span>
					</template>
				</small>
			</div>
			<div class="d-flex flex-wrap gap-2 align-items-center">
				<button v-if="isEditing && form.status !== -2" type="button" class="btn btn-outline-danger btn-sm"
					:disabled="saving" @click="remove">Mettre à la corbeille</button>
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

		<div v-if="loading" class="py-3"><spinner /></div>

		<div v-else class="dashboard-editor-workspace">
			<dashboard-sidebar v-model:active-tab="activeTab" :form="form" :directory="directory"
				:charts="charts" :roles="roles" />

			<dashboard-preview :form="form" :preview="preview" :previewing="previewing"
				:preview-error="previewError" :values="values" @refresh="runPreview" />
		</div>
	</section>
</template>

<script>
import DashboardPreview from './dashboard/DashboardPreview.vue'
import DashboardSidebar from './dashboard/DashboardSidebar.vue'

function emptyDashboard() {
	return {
		title: '',
		description: '',
		required_role_id: null,
		status: 0,
		tabs: [{ id: 'main', title: 'Vue d’ensemble' }],
		parameters: [],
		widgets: [],
	}
}

export default {
	components: { DashboardPreview, DashboardSidebar },
	props: {
		directory: { type: Object, required: true },
		dashboardId: { type: Number, default: null },
	},
	emits: ['saved', 'close'],
	data() {
		return {
			loading: true,
			error: '',
			saving: false,
			previewing: false,
			previewError: '',
			preview: null,
			previewTimer: null,
			previewRequestId: 0,
			suppressPreview: false,
			disposed: false,
			activeTab: 'general',
			form: emptyDashboard(),
			charts: [],
			roles: [],
			values: {},
		}
	},
	computed: {
		isEditing() {
			return this.dashboardId !== null
		},
		canSubmit() {
			return this.form.title.trim() !== ''
		},
		configSignature() {
			return JSON.stringify({ config: this.buildConfig(), values: this.values })
		},
	},
	watch: {
		'form.parameters': {
			deep: true,
			handler() { this.ensureParameterDefaults() },
		},
		configSignature() {
			this.schedulePreview()
		},
	},
	async mounted() {
		await this.load()
	},
	beforeUnmount() {
		this.disposed = true
		window.clearTimeout(this.previewTimer)
	},
	methods: {
		async load() {
			this.suppressPreview = true
			this.loading = true
			this.error = ''
			this.previewError = ''
			this.preview = null

			try {
				const [chartsResponse, dashboardsResponse] = await Promise.all([
					this.api.get('/administrator/api/dataviz/charts'),
					this.api.get('/administrator/api/dataviz/dashboards'),
				])

				this.charts = chartsResponse.charts ?? []
				this.roles = dashboardsResponse.roles ?? []

				if (this.dashboardId === null) {
					this.form = emptyDashboard()
				} else {
					const dashboard = await this.api.get(`/administrator/api/dataviz/dashboards/${this.dashboardId}`)
					const config = dashboard.config ?? {}

					this.form = {
						title: dashboard.title ?? '',
						description: dashboard.description ?? '',
						required_role_id: dashboard.required_role_id ?? null,
						status: dashboard.status ?? 0,
						tabs: (config.tabs ?? []).map(tab => ({ id: tab.id ?? '', title: tab.title ?? '' })),
						parameters: (config.parameters ?? []).map(parameter => ({
							name: parameter.name ?? '',
							label: parameter.label ?? '',
							type: parameter.type ?? 'string',
							default: this.defaultToInput(parameter.default, parameter.type),
							choicesText: (parameter.choices ?? [])
								.map(choice => `${choice.value}|${choice.label}`)
								.join('\n'),
						})),
						widgets: (config.widgets ?? []).map(widget => ({
							id: widget.id ?? '',
							chart_id: widget.chart_id ?? 0,
							tab_id: widget.tab_id ?? (config.tabs?.[0]?.id ?? 'main'),
							title: widget.title ?? '',
							width: widget.width ?? 6,
							bindings: { ...(widget.bindings ?? {}) },
						})),
					}
				}

				if (!this.form.tabs.length) {
					this.form.tabs = [{ id: 'main', title: 'Vue d’ensemble' }]
				}

				this.ensureParameterDefaults()
			} catch (error) {
				this.error = 'Impossible de charger le dashboard.'
			} finally {
				this.loading = false
				this.suppressPreview = false
				this.$nextTick(() => this.schedulePreview())
			}
		},
		defaultToInput(value, type) {
			if (value === null || value === undefined) return ''
			if (type === 'boolean') return value ? '1' : '0'
			if (type === 'list') return Array.isArray(value) ? value.join(', ') : String(value)
			if (type === 'datetime') return String(value).replace(' ', 'T').slice(0, 16)
			return String(value)
		},
		ensureParameterDefaults() {
			for (const parameter of this.form.parameters) {
				const name = String(parameter.name ?? '').trim()
				if (name === '' || this.values[name] !== undefined) continue

				const value = parameter.default
				if (value === '' || value === null || value === undefined) continue

				this.values[name] = value
			}
		},
		parseChoices(text) {
			return String(text || '')
				.split(/\r?\n/)
				.map(line => {
					const [value, ...label] = line.split('|')
					const trimmed = String(value ?? '').trim()
					if (trimmed === '') return null
					return { value: trimmed, label: label.join('|').trim() || trimmed }
				})
				.filter(Boolean)
		},
		normalizeDefault(parameter) {
			const value = parameter.default
			if (value === '' || value === null || value === undefined) return null
			if (parameter.type === 'number') {
				const number = Number(value)
				return Number.isFinite(number) ? number : null
			}
			if (parameter.type === 'boolean') {
				if (value === '1' || value === true) return true
				if (value === '0' || value === false) return false
				return null
			}
			if (parameter.type === 'list') {
				return String(value).split(',').map(item => item.trim()).filter(Boolean)
			}
			if (parameter.type === 'datetime') {
				return String(value).replace('T', ' ')
			}
			return String(value)
		},
		buildConfig() {
			return {
				tabs: this.form.tabs
					.filter(tab => tab.id && tab.title.trim() !== '')
					.map(tab => ({ id: tab.id, title: tab.title.trim() })),
				parameters: this.form.parameters
					.filter(parameter => String(parameter.name ?? '').trim() !== '')
					.map(parameter => ({
						name: String(parameter.name).trim(),
						label: String(parameter.label ?? '').trim() || String(parameter.name).trim(),
						type: parameter.type,
						default: this.normalizeDefault(parameter),
						choices: parameter.type === 'select' ? this.parseChoices(parameter.choicesText) : [],
					})),
				widgets: this.form.widgets.map(widget => ({
					id: widget.id,
					chart_id: widget.chart_id,
					tab_id: widget.tab_id,
					title: String(widget.title ?? '').trim(),
					width: Number(widget.width) || 6,
					bindings: Object.fromEntries(
						Object.entries(widget.bindings ?? {}).filter(([, source]) => source !== ''),
					),
				})),
			}
		},
		buildValues() {
			const values = {}

			for (const parameter of this.form.parameters) {
				const name = String(parameter.name ?? '').trim()
				const raw = this.values[name]
				if (name === '') continue

				if (raw === '' || raw === null || raw === undefined) {
					// Effacement explicite, sans revenir au défaut du paramètre.
					values[name] = ''
					continue
				}

				if (parameter.type === 'list') {
					values[name] = String(raw).split(',').map(item => item.trim()).filter(Boolean)
				} else if (parameter.type === 'number') {
					values[name] = Number(raw)
				} else if (parameter.type === 'datetime') {
					values[name] = String(raw).replace('T', ' ')
				} else {
					values[name] = raw
				}
			}

			return values
		},
		schedulePreview() {
			window.clearTimeout(this.previewTimer)
			if (this.suppressPreview || this.buildConfig().widgets.length === 0) return
			this.previewTimer = window.setTimeout(() => this.runPreview(), 700)
		},
		async runPreview() {
			const requestId = ++this.previewRequestId
			this.previewing = true
			this.previewError = ''

			try {
				const result = await this.api.post('/administrator/api/dataviz/dashboards/preview', {
					data: { config: this.buildConfig(), values: this.buildValues() },
				}, false, { silent: true })

				if (this.disposed || requestId !== this.previewRequestId) return
				this.preview = result
			} catch (error) {
				if (this.disposed || requestId !== this.previewRequestId) return
				this.preview = null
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
					required_role_id: this.form.required_role_id || null,
					status: this.form.status,
					config: this.buildConfig(),
				}
				const url = this.isEditing
					? `/administrator/api/dataviz/dashboards/${this.dashboardId}/update`
					: '/administrator/api/dataviz/dashboards'
				const result = await this.api.post(url, { data: payload }, false)

				this.$emit('saved', result)

				if (closeAfter) {
					this.$emit('close')
					return
				}

				if (!this.isEditing) {
					this.$router.replace({ name: 'admin-dataviz-dashboard-edit', params: { dashboardId: result.id } })
				}
			} catch (error) {
				this.error = error?.response?.data?.message || 'L’enregistrement a échoué.'
			} finally {
				this.saving = false
			}
		},
		async remove() {
			if (!this.isEditing) return
			const confirmed = await this.askYesNoAsync('Mettre ce dashboard à la corbeille ?')
			if (!confirmed) return

			this.saving = true
			this.error = ''

			try {
				// La suppression définitive se fait depuis la corbeille de la liste.
				await this.api.post(
					`/administrator/api/dataviz/dashboards/${this.dashboardId}/status`,
					{ data: { status: -2 } },
					false,
				)
				this.$emit('saved', null)
				this.$emit('close')
			} catch (error) {
				this.error = error?.response?.data?.message || 'La mise à la corbeille a échoué.'
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.dashboard-editor-header {
	padding-bottom: .75rem;
	border-bottom: 1px solid var(--bs-border-color, #d9e0e8);
	margin-bottom: 1rem;
}

.dashboard-editor-workspace {
	display: grid;
	grid-template-columns: minmax(360px, 420px) minmax(0, 1fr);
	min-height: calc(100vh - 190px);
	overflow: hidden;
	background: var(--bs-body-bg, #fff);
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .65rem;
}

@media (max-width: 900px) {
	.dashboard-editor-workspace {
		grid-template-columns: 1fr;
	}

	.dashboard-editor-workspace > :deep(.dashboard-editor-sidebar) {
		min-height: 320px;
		border-right: 0;
		border-bottom: 1px solid var(--bs-border-color, #d9e0e8);
	}
}
</style>
