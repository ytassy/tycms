<template>
	<div class="chart-editor-sidebar">
		<nav class="chart-editor-rail" aria-label="Sections du graphique">
			<button v-for="tab in tabs" :key="tab.id" type="button" class="chart-editor-tab"
				:class="{ 'chart-editor-tab--active': activeTab === tab.id }"
				:title="tab.label" :aria-label="tab.label" :aria-pressed="activeTab === tab.id"
				@click="$emit('update:activeTab', tab.id)">
				<i :class="tab.icon" aria-hidden="true"></i>
			</button>
		</nav>

		<div class="chart-editor-panel">
			<div class="chart-editor-panel-content">
				<chart-general-panel v-if="activeTab === 'general'" :form="form" :directory="directory"
					:dataset="dataset" :columns="columns" @apply-dataset="$emit('apply-dataset')" />

				<chart-data-panel v-else-if="activeTab === 'data'" :form="form" :columns="columns"
					:dataset-parameters="datasetParameters"
					:available-aggregations="availableAggregations"
					:is-aggregate-dataset="isAggregateDataset"
					:is-temporal-dimension="isTemporalDimension" />

				<chart-filters-panel v-else-if="activeTab === 'filters'" :form="form" :columns="columns" />

				<chart-display-panel v-else :form="form" :available-types="availableTypes"
					@set-type="$emit('set-type', $event)" />
			</div>
		</div>
	</div>
</template>

<script>
import ChartDataPanel from './panels/ChartDataPanel.vue'
import ChartDisplayPanel from './panels/ChartDisplayPanel.vue'
import ChartFiltersPanel from './panels/ChartFiltersPanel.vue'
import ChartGeneralPanel from './panels/ChartGeneralPanel.vue'

export default {
	components: { ChartDataPanel, ChartDisplayPanel, ChartFiltersPanel, ChartGeneralPanel },
	props: {
		form: { type: Object, required: true },
		directory: { type: Object, required: true },
		activeTab: { type: String, default: 'general' },
		dataset: { type: Object, default: null },
		columns: { type: Array, default: () => [] },
		datasetParameters: { type: Array, default: () => [] },
		availableTypes: { type: Array, default: () => [] },
		availableAggregations: { type: Array, default: () => [] },
		isAggregateDataset: { type: Boolean, default: false },
		isTemporalDimension: { type: Boolean, default: false },
	},
	emits: ['update:activeTab', 'apply-dataset', 'set-type'],
	data() {
		return {
			tabs: [
				{ id: 'general', label: 'Général', icon: 'fa-solid fa-sliders' },
				{ id: 'data', label: 'Données', icon: 'fa-solid fa-database' },
				{ id: 'filters', label: 'Filtres', icon: 'fa-solid fa-filter' },
				{ id: 'display', label: 'Affichage', icon: 'fa-solid fa-palette' },
			],
		}
	},
}
</script>

<style scoped>
.chart-editor-sidebar {
	display: flex;
	min-width: 0;
	min-height: 0;
	border-right: 1px solid var(--bs-border-color, #d9e0e8);
}

.chart-editor-rail {
	display: flex;
	flex: none;
	flex-direction: column;
	align-items: center;
	gap: .25rem;
	width: 56px;
	padding: .5rem .25rem;
	background: var(--bs-tertiary-bg, #f4f6f8);
	border-right: 1px solid var(--bs-border-color, #d9e0e8);
}

.chart-editor-tab {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 2.5rem;
	height: 2.5rem;
	padding: 0;
	border: 0;
	border-radius: .4rem;
	background: transparent;
	color: var(--bs-secondary-color, #48566b);
	font-size: 1.1rem;
}

.chart-editor-tab:hover,
.chart-editor-tab--active {
	background: var(--bs-primary-bg-subtle, #dceafc);
	color: var(--bs-primary, #0a58ca);
}

.chart-editor-tab:focus-visible {
	outline: 2px solid var(--bs-primary, #0d6efd);
	outline-offset: 2px;
}

.chart-editor-panel {
	width: calc(100% - 56px);
	min-height: 0;
	overflow: auto;
}

.chart-editor-panel-content {
	padding: 1rem;
}
</style>
