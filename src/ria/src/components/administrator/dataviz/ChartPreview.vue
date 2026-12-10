<template>
	<main class="chart-editor-preview" aria-label="Aperçu du graphique">
		<div class="chart-preview-toolbar">
			<div class="btn-group btn-group-sm" role="group" aria-label="Type de graphique">
				<button v-for="type in availableTypes" :key="'quick-' + type.value" type="button"
					class="btn" :class="form.type === type.value ? 'btn-secondary' : 'btn-outline-secondary'"
					:title="type.label" :aria-label="type.label" :aria-pressed="form.type === type.value"
					@click="$emit('set-type', type.value)">
					<i :class="type.icon" aria-hidden="true"></i>
				</button>
			</div>

			<span v-if="dataset" class="badge text-bg-light ms-2 text-truncate">{{ dataset.label }}</span>

			<span v-if="previewing" class="spinner-border spinner-border-sm text-primary ms-auto"
				role="status" aria-label="Actualisation de l’aperçu" />

			<button type="button" class="btn btn-sm btn-outline-secondary"
				:class="{ 'ms-auto': !previewing, 'ms-2': previewing }"
				:disabled="previewing || !canPreview" @click="$emit('refresh')">
				<i class="fa-solid fa-rotate me-1"></i>Rafraîchir
			</button>
		</div>

		<div class="chart-preview-body">
			<div v-if="previewError" class="alert alert-warning" role="alert">{{ previewError }}</div>

			<div v-if="!canPreview" class="chart-preview-empty">
				<i class="fa-solid fa-chart-simple" aria-hidden="true"></i>
				<p>Choisissez un dataset puis ses dimensions et ses métriques pour voir l’aperçu.</p>
			</div>

			<div v-else-if="testResult" class="chart-preview-card">
				<div class="chart-preview-heading">
					<div class="min-width-0">
						<h2 class="h5 mb-0 text-truncate">{{ form.title || 'Graphique sans titre' }}</h2>
						<small class="text-body-secondary">{{ typeLabel }} · {{ dataset?.label }}</small>
					</div>
					<span class="badge text-bg-light text-nowrap">{{ testResult.rows.length }} point(s)</span>
				</div>

				<chart-renderer :type="form.type" :columns="testResult.columns"
					:rows="testResult.rows" :options="form.options" :height="previewHeight" />

				<div v-if="testResult.truncated" class="small text-body-secondary mt-2">
					Résultat tronqué à {{ testResult.rows.length }} points.
				</div>
			</div>

			<div v-else-if="previewing" class="chart-preview-empty">
				<spinner />
			</div>

			<div v-else class="chart-preview-empty">
				<i class="fa-solid fa-chart-simple" aria-hidden="true"></i>
				<p>L’aperçu apparaîtra ici dès que la configuration sera valide.</p>
			</div>
		</div>
	</main>
</template>

<script>
import ChartRenderer from './ChartRenderer.vue'

export default {
	components: { ChartRenderer },
	props: {
		form: { type: Object, required: true },
		dataset: { type: Object, default: null },
		typeLabel: { type: String, default: '' },
		availableTypes: { type: Array, default: () => [] },
		testResult: { type: Object, default: null },
		previewing: { type: Boolean, default: false },
		previewError: { type: String, default: '' },
		canPreview: { type: Boolean, default: false },
		previewHeight: { type: Number, default: 480 },
	},
	emits: ['set-type', 'refresh'],
}
</script>

<style scoped>
.chart-editor-preview {
	display: flex;
	flex-direction: column;
	min-width: 0;
	min-height: 0;
	background: var(--bs-tertiary-bg, #eef2f6);
}

.chart-preview-toolbar {
	display: flex;
	align-items: center;
	gap: .5rem;
	flex-wrap: wrap;
	padding: .5rem .75rem;
	background: var(--bs-body-bg, #fff);
	border-bottom: 1px solid var(--bs-border-color, #d9e0e8);
}

.chart-preview-body {
	flex: 1;
	min-height: 0;
	overflow: auto;
	padding: 1rem;
}

.chart-preview-card {
	width: 100%;
	max-width: 1200px;
	margin: 0 auto;
	padding: 1rem;
	background: var(--bs-body-bg, #fff);
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .65rem;
	box-shadow: 0 .25rem 1rem rgb(15 23 42 / 6%);
}

.chart-preview-heading {
	display: flex;
	align-items: flex-start;
	gap: 1rem;
	margin-bottom: .75rem;
}

.chart-preview-empty {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	min-height: 320px;
	padding: 2rem;
	color: var(--bs-secondary-color, #6c757d);
	text-align: center;
}

.chart-preview-empty > i {
	margin-bottom: .75rem;
	font-size: 2.5rem;
	opacity: .55;
}

.chart-preview-empty p {
	max-width: 34rem;
	margin: 0;
}
</style>
