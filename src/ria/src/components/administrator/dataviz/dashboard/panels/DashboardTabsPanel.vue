<template>
	<div>
		<div class="d-flex align-items-center mb-3">
			<h2 class="h5 mb-0">Onglets</h2>
			<button type="button" class="btn btn-outline-secondary btn-sm ms-auto" @click="addTab">
				<i class="fa-solid fa-plus me-1"></i>Ajouter
			</button>
		</div>

		<div v-for="(tab, index) in form.tabs" :key="tab.id" class="dashboard-tab-card">
			<div class="d-flex align-items-center gap-2">
				<span class="badge text-bg-light text-nowrap">#{{ index + 1 }}</span>
				<input v-model="tab.title" class="form-control form-control-sm" maxlength="100"
					:aria-label="'Titre de l’onglet ' + (index + 1)">
				<button type="button" class="btn btn-link btn-sm p-0" :disabled="index === 0"
					title="Monter l’onglet" aria-label="Monter l’onglet" @click="moveTab(index, -1)">
					<i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
				</button>
				<button type="button" class="btn btn-link btn-sm p-0" :disabled="index >= form.tabs.length - 1"
					title="Descendre l’onglet" aria-label="Descendre l’onglet" @click="moveTab(index, 1)">
					<i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
				</button>
				<button type="button" class="btn btn-outline-danger btn-sm"
					:disabled="form.tabs.length <= 1" @click="removeTab(index)">Retirer</button>
			</div>
		</div>

		<p class="form-text">
			Les widgets sont rattachés à un onglet. Supprimer un onglet replace ses widgets
			sur le premier onglet restant.
		</p>
	</div>
</template>

<script>
export default {
	props: {
		form: { type: Object, required: true },
	},
	methods: {
		addTab() {
			this.form.tabs.push({
				id: 'tab-' + Math.random().toString(36).slice(2, 8),
				title: 'Nouvel onglet',
			})
		},
		moveTab(index, offset) {
			const tabs = this.form.tabs
			const target = index + offset
			if (target < 0 || target >= tabs.length) return
			;[tabs[index], tabs[target]] = [tabs[target], tabs[index]]
		},
		removeTab(index) {
			if (this.form.tabs.length <= 1) return
			const [removed] = this.form.tabs.splice(index, 1)
			const fallback = this.form.tabs[0].id

			for (const widget of this.form.widgets) {
				if (widget.tab_id === removed.id) widget.tab_id = fallback
			}
		},
	},
}
</script>

<style scoped>
.dashboard-tab-card {
	padding: .6rem;
	margin-bottom: .6rem;
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .5rem;
	background: var(--bs-tertiary-bg, #f8f9fb);
}
</style>
