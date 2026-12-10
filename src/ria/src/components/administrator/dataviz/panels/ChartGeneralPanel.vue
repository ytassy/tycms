<template>
	<div>
		<h2 class="h5 mb-3">Général</h2>

		<div class="mb-3">
			<label class="form-label" for="chart-title">Titre</label>
			<input id="chart-title" v-model="form.title" class="form-control" maxlength="255">
		</div>

		<div class="mb-3">
			<label class="form-label" for="chart-description">Description</label>
			<textarea id="chart-description" v-model="form.description" class="form-control"
				rows="3" maxlength="2000"></textarea>
		</div>

		<div class="mb-2">
			<label class="form-label" for="chart-dataset">Dataset</label>
			<select id="chart-dataset" v-model="form.dataset_ref" class="form-select"
				@change="$emit('apply-dataset')">
				<option value="" disabled>Choisir un dataset</option>
				<option v-for="item in directory.datasets" :key="item.id" :value="item.id">
					{{ item.label }} ({{ item.origin === 'sql' ? 'SQL' : 'code' }})
				</option>
			</select>
			<div class="form-text">Changer de dataset réinitialise la configuration.</div>
		</div>

		<div v-if="dataset" class="d-flex flex-wrap gap-2 mt-3">
			<span class="badge text-bg-light">{{ dataset.origin === 'sql' ? 'Dataset SQL' : 'Dataset de code' }}</span>
			<span class="badge text-bg-light">{{ dataset.mode === 'aggregate' ? 'Agrégé' : 'Détail' }}</span>
			<span class="badge text-bg-light">{{ columns.length }} colonnes</span>
		</div>
	</div>
</template>

<script>
export default {
	props: {
		form: { type: Object, required: true },
		directory: { type: Object, required: true },
		dataset: { type: Object, default: null },
		columns: { type: Array, default: () => [] },
	},
	emits: ['apply-dataset'],
}
</script>
