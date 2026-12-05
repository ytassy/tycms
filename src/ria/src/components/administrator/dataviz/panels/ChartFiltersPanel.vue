<template>
	<div>
		<div class="d-flex align-items-center">
			<h2 class="h5 mb-0">Filtres</h2>
			<button type="button" class="btn btn-outline-secondary btn-sm ms-auto"
				:disabled="form.filters.length >= 10" @click="addFilter">
				<i class="fa-solid fa-plus me-1"></i>Ajouter
			</button>
		</div>

		<p v-if="!form.filters.length" class="text-body-secondary mt-3 mb-0">
			Aucun filtre. Le graphique utilise toutes les lignes autorisées du dataset.
		</p>

		<div v-for="(filter, index) in form.filters" :key="'filter-' + index" class="chart-filter-card">
			<div class="row g-2">
				<div class="col-12">
					<label class="form-label">Colonne</label>
					<select v-model="filter.column" class="form-select form-select-sm">
						<option v-for="column in columns" :key="column.name" :value="column.name">
							{{ column.label }}
						</option>
					</select>
				</div>
				<div class="col-12">
					<label class="form-label">Opérateur</label>
					<select v-model="filter.operator" class="form-select form-select-sm">
						<option v-for="operator in filterOperators" :key="operator.value"
							:value="operator.value">{{ operator.label }}</option>
					</select>
				</div>
				<div class="col-12">
					<label class="form-label">Valeur</label>
					<input v-model="filter.value" class="form-control form-control-sm"
						:placeholder="filterPlaceholder(filter)">
				</div>
				<div class="col-12 text-end">
					<button type="button" class="btn btn-outline-danger btn-sm"
						@click="removeFilter(index)">Retirer</button>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
export default {
	props: {
		form: { type: Object, required: true },
		columns: { type: Array, default: () => [] },
	},
	data() {
		return {
			filterOperators: [
				{ value: 'eq', label: 'Égal à' },
				{ value: 'neq', label: 'Différent de' },
				{ value: 'in', label: 'Dans la liste' },
				{ value: 'contains', label: 'Contient' },
				{ value: 'gte', label: 'Supérieur ou égal' },
				{ value: 'lte', label: 'Inférieur ou égal' },
				{ value: 'between', label: 'Entre' },
			],
		}
	},
	methods: {
		addFilter() {
			if (this.form.filters.length >= 10) return
			this.form.filters.push({ column: this.columns[0]?.name ?? '', operator: 'eq', value: '' })
		},
		removeFilter(index) {
			this.form.filters.splice(index, 1)
		},
		filterPlaceholder(filter) {
			if (filter.operator === 'in') return 'a, b, c'
			if (filter.operator === 'between') return 'min, max'
			return ''
		},
	},
}
</script>

<style scoped>
.chart-filter-card {
	padding: .75rem;
	margin-top: .75rem;
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .5rem;
	background: var(--bs-tertiary-bg, #f8f9fb);
}

.form-label {
	font-size: .82rem;
	margin-bottom: .25rem;
}
</style>
