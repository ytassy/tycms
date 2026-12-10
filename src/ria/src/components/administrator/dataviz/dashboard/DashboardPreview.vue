<template>
	<main class="dashboard-preview">
		<div class="dashboard-preview-toolbar">
			<nav class="nav nav-pills nav-sm" aria-label="Onglets du dashboard">
				<button v-for="tab in form.tabs" :key="tab.id" type="button" class="nav-link"
					:class="{ active: dashboardTab === tab.id }" @click="dashboardTab = tab.id">
					{{ tab.title }}
				</button>
			</nav>

			<span v-if="previewing" class="spinner-border spinner-border-sm text-primary ms-auto"
				role="status" aria-label="Actualisation de l’aperçu" />

			<button type="button" class="btn btn-sm btn-outline-secondary"
				:class="{ 'ms-auto': !previewing, 'ms-2': previewing }" :disabled="previewing"
				@click="$emit('refresh')">
				<i class="fa-solid fa-rotate me-1"></i>Rafraîchir
			</button>
		</div>

		<div class="dashboard-preview-body">
			<div v-if="previewError" class="alert alert-warning" role="alert">{{ previewError }}</div>

			<div v-if="form.parameters.length" class="dashboard-parameters">
				<div v-for="parameter in form.parameters" :key="parameter.name" class="dashboard-parameter">
					<label class="form-label">{{ parameter.label || parameter.name }}</label>
					<select v-if="parameter.type === 'boolean'" v-model="values[parameter.name]"
						class="form-select form-select-sm">
						<option value="">Non renseigné</option>
						<option value="1">Oui</option>
						<option value="0">Non</option>
					</select>
					<select v-else-if="parameter.type === 'select'" v-model="values[parameter.name]"
						class="form-select form-select-sm">
						<option value="">Non renseigné</option>
						<option v-for="choice in parameterChoices(parameter)" :key="choice.value"
							:value="choice.value">{{ choice.label }}</option>
					</select>
					<input v-else-if="parameter.type === 'date'" v-model="values[parameter.name]"
						type="date" class="form-control form-control-sm">
					<input v-else-if="parameter.type === 'datetime'" v-model="values[parameter.name]"
						type="datetime-local" class="form-control form-control-sm">
					<input v-else-if="parameter.type === 'number'" v-model="values[parameter.name]"
						type="number" step="any" class="form-control form-control-sm">
					<input v-else v-model="values[parameter.name]" class="form-control form-control-sm"
						:placeholder="parameter.type === 'list' ? 'a, b' : ''">
				</div>
			</div>

			<div v-if="!preview" class="dashboard-preview-empty">
				<i class="fa-solid fa-table-columns" aria-hidden="true"></i>
				<p>Ajoutez des widgets puis actualisez l’aperçu.</p>
			</div>

			<div v-else-if="!activeWidgets.length" class="dashboard-preview-empty">
				<i class="fa-solid fa-table-columns" aria-hidden="true"></i>
				<p>Aucun widget sur cet onglet.</p>
			</div>

			<div v-else class="dashboard-grid">
				<article v-for="widget in activeWidgets" :key="widget.id" class="dashboard-widget"
					:style="{ gridColumn: 'span ' + clampedWidth(widget.width) }">
					<div class="dashboard-widget-heading">
						<h2 class="h6 mb-0 text-truncate">{{ widget.title }}</h2>
						<span class="badge text-bg-light text-nowrap">{{ clampedWidth(widget.width) }}/12</span>
					</div>

					<div v-if="widget.error" class="alert alert-warning py-2 mb-0">{{ widget.error }}</div>
					<chart-renderer v-else :type="widget.type" :columns="widget.columns" :rows="widget.rows"
						:options="widget.options ?? {}" :height="280" />
				</article>
			</div>
		</div>
	</main>
</template>

<script>
import ChartRenderer from './../ChartRenderer.vue'

export default {
	components: { ChartRenderer },
	props: {
		form: { type: Object, required: true },
		preview: { type: Object, default: null },
		previewing: { type: Boolean, default: false },
		previewError: { type: String, default: '' },
		values: { type: Object, required: true },
	},
	emits: ['refresh'],
	data() {
		return {
			dashboardTab: this.form.tabs[0]?.id ?? 'main',
		}
	},
	computed: {
		activeWidgets() {
			return (this.preview?.widgets ?? []).filter(widget => widget.tab_id === this.dashboardTab)
		},
	},
	watch: {
		'form.tabs': {
			deep: true,
			handler(tabs) {
				if (!tabs.some(tab => tab.id === this.dashboardTab)) {
					this.dashboardTab = tabs[0]?.id ?? 'main'
				}
			},
		},
	},
	methods: {
		parameterChoices(parameter) {
			if (Array.isArray(parameter.choices)) return parameter.choices

			return String(parameter.choicesText || '')
				.split(/\r?\n/)
				.map(line => {
					const [value, ...label] = line.split('|')
					const trimmed = String(value ?? '').trim()
					if (trimmed === '') return null
					return { value: trimmed, label: label.join('|').trim() || trimmed }
				})
				.filter(Boolean)
		},
		clampedWidth(width) {
			const value = Number(width)
			return Number.isFinite(value) ? Math.max(1, Math.min(12, Math.round(value))) : 6
		},
	},
}
</script>

<style scoped>
.dashboard-preview {
	display: flex;
	flex-direction: column;
	min-width: 0;
	min-height: 0;
	background: var(--bs-tertiary-bg, #eef2f6);
}

.dashboard-preview-toolbar {
	display: flex;
	align-items: center;
	gap: .5rem;
	flex-wrap: wrap;
	padding: .5rem .75rem;
	background: var(--bs-body-bg, #fff);
	border-bottom: 1px solid var(--bs-border-color, #d9e0e8);
}

.dashboard-preview-toolbar .nav-link {
	padding: .25rem .65rem;
	font-size: .9rem;
}

.dashboard-preview-body {
	flex: 1;
	min-height: 0;
	overflow: auto;
	padding: 1rem;
}

.dashboard-parameters {
	display: flex;
	flex-wrap: wrap;
	gap: .75rem;
	margin-bottom: 1rem;
	padding: .75rem;
	background: var(--bs-body-bg, #fff);
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .65rem;
}

.dashboard-parameter {
	min-width: 150px;
}

.dashboard-parameter .form-label {
	font-size: .8rem;
	margin-bottom: .2rem;
}

.dashboard-grid {
	display: grid;
	grid-template-columns: repeat(12, minmax(0, 1fr));
	gap: 1rem;
	align-items: start;
}

.dashboard-widget {
	min-width: 0;
	padding: 1rem;
	background: var(--bs-body-bg, #fff);
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .65rem;
	box-shadow: 0 .25rem 1rem rgb(15 23 42 / 5%);
}

.dashboard-widget-heading {
	display: flex;
	align-items: center;
	gap: .5rem;
	margin-bottom: .5rem;
}

.dashboard-preview-empty {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	min-height: 300px;
	padding: 2rem;
	color: var(--bs-secondary-color, #6c757d);
	text-align: center;
}

.dashboard-preview-empty > i {
	margin-bottom: .75rem;
	font-size: 2.5rem;
	opacity: .55;
}

.dashboard-preview-empty p {
	max-width: 34rem;
	margin: 0;
}

@media (max-width: 900px) {
	.dashboard-widget {
		grid-column: span 12 !important;
	}
}
</style>
