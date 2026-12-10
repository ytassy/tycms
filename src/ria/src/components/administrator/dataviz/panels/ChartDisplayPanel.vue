<template>
	<div>
		<h2 class="h5 mb-3">Affichage</h2>

		<label class="form-label">Type de graphique</label>
		<div class="chart-type-grid mb-3">
			<button v-for="type in availableTypes" :key="type.value" type="button"
				class="chart-type-option" :class="{ 'chart-type-option--active': form.type === type.value }"
				:aria-pressed="form.type === type.value" @click="$emit('set-type', type.value)">
				<i :class="type.icon" aria-hidden="true"></i>
				<span>{{ type.label }}</span>
			</button>
		</div>

		<div class="mb-3">
			<label class="form-label" for="chart-limit">Limite de points</label>
			<input id="chart-limit" v-model.number="form.limit" type="number" min="1" max="500"
				class="form-control">
		</div>

		<div v-if="['line', 'bar', 'area'].includes(form.type)" class="form-check mb-2">
			<input id="chart-stacked" v-model="form.options.stacked" class="form-check-input" type="checkbox">
			<label class="form-check-label" for="chart-stacked">Barres ou aires empilées</label>
		</div>

		<div v-if="!(form.type === 'pie' && form.dimensions.length > 1)" class="form-check">
			<input id="chart-legend" v-model="form.options.show_legend" class="form-check-input" type="checkbox">
			<label class="form-check-label" for="chart-legend">Afficher la légende</label>
		</div>
	</div>
</template>

<script>
export default {
	props: {
		form: { type: Object, required: true },
		availableTypes: { type: Array, default: () => [] },
	},
	emits: ['set-type'],
}
</script>

<style scoped>
.form-label {
	font-size: .82rem;
	margin-bottom: .25rem;
}

.chart-type-grid {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: .5rem;
}

.chart-type-option {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: .25rem;
	padding: .6rem .4rem;
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .5rem;
	background: var(--bs-body-bg, #fff);
	color: var(--bs-body-color, #212529);
	font-size: .82rem;
}

.chart-type-option:hover,
.chart-type-option--active {
	border-color: var(--bs-primary, #0d6efd);
	background: var(--bs-primary-bg-subtle, #dceafc);
	color: var(--bs-primary, #0a58ca);
}

.chart-type-option i {
	font-size: 1.05rem;
}
</style>
