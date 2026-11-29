<template>
	<div>
		<div v-if="source.mode === 'automation'" class="alert alert-info py-2 mb-0">
			Options préparées par le scénario « {{ source.scenario_key }} ».
		</div>

		<template v-else>
			<div v-for="(option, index) in source.options" :key="index" class="d-flex gap-1 mb-1">
				<input v-model="option.value" class="form-control form-control-sm" placeholder="valeur" aria-label="Valeur de l’option">
				<input v-model="option.label" class="form-control form-control-sm" placeholder="libellé" aria-label="Libellé de l’option">
				<label class="form-check form-check-inline mb-0 align-self-center">
					<input v-model="option.disabled" class="form-check-input" type="checkbox">
					<span class="form-check-label small">Désactivée</span>
				</label>
				<button type="button" class="btn btn-sm btn-outline-danger" @click="remove(index)">×</button>
			</div>
			<button type="button" class="btn btn-sm btn-outline-secondary" @click="add">+ Option</button>
		</template>
	</div>
</template>

<script>
export default {
	props: {
		source: { type: Object, required: true },
	},
	methods: {
		add() { this.source.options.push({ value: '', label: '', disabled: false }) },
		remove(index) { this.source.options.splice(index, 1) },
	},
}
</script>
