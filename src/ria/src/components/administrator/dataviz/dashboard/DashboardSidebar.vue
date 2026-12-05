<template>
	<div class="dashboard-editor-sidebar">
		<nav class="dashboard-editor-rail" aria-label="Sections du dashboard">
			<button v-for="tab in tabs" :key="tab.id" type="button" class="dashboard-editor-tab"
				:class="{ 'dashboard-editor-tab--active': activeTab === tab.id }"
				:title="tab.label" :aria-label="tab.label" :aria-pressed="activeTab === tab.id"
				@click="$emit('update:activeTab', tab.id)">
				<i :class="tab.icon" aria-hidden="true"></i>
			</button>
		</nav>

		<div class="dashboard-editor-panel">
			<div class="dashboard-editor-panel-content">
				<dashboard-general-panel v-if="activeTab === 'general'" :form="form" :roles="roles" />
				<dashboard-tabs-panel v-else-if="activeTab === 'tabs'" :form="form" />
				<dashboard-parameters-panel v-else-if="activeTab === 'parameters'" :form="form" />
				<dashboard-widgets-panel v-else :form="form" :charts="charts" :directory="directory" />
			</div>
		</div>
	</div>
</template>

<script>
import DashboardGeneralPanel from './panels/DashboardGeneralPanel.vue'
import DashboardParametersPanel from './panels/DashboardParametersPanel.vue'
import DashboardTabsPanel from './panels/DashboardTabsPanel.vue'
import DashboardWidgetsPanel from './panels/DashboardWidgetsPanel.vue'

export default {
	components: {
		DashboardGeneralPanel,
		DashboardParametersPanel,
		DashboardTabsPanel,
		DashboardWidgetsPanel,
	},
	props: {
		form: { type: Object, required: true },
		directory: { type: Object, required: true },
		charts: { type: Array, default: () => [] },
		roles: { type: Array, default: () => [] },
		activeTab: { type: String, default: 'general' },
	},
	emits: ['update:activeTab'],
	data() {
		return {
			tabs: [
				{ id: 'general', label: 'Général', icon: 'fa-solid fa-gear' },
				{ id: 'tabs', label: 'Onglets', icon: 'fa-solid fa-table-columns' },
				{ id: 'parameters', label: 'Paramètres', icon: 'fa-solid fa-sliders' },
				{ id: 'widgets', label: 'Widgets', icon: 'fa-solid fa-puzzle-piece' },
			],
		}
	},
}
</script>

<style scoped>
.dashboard-editor-sidebar {
	display: flex;
	min-width: 0;
	min-height: 0;
	border-right: 1px solid var(--bs-border-color, #d9e0e8);
}

.dashboard-editor-rail {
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

.dashboard-editor-tab {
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

.dashboard-editor-tab:hover,
.dashboard-editor-tab--active {
	background: var(--bs-primary-bg-subtle, #dceafc);
	color: var(--bs-primary, #0a58ca);
}

.dashboard-editor-tab:focus-visible {
	outline: 2px solid var(--bs-primary, #0d6efd);
	outline-offset: 2px;
}

.dashboard-editor-panel {
	width: calc(100% - 56px);
	min-height: 0;
	overflow: auto;
}

.dashboard-editor-panel-content {
	padding: 1rem;
}
</style>
