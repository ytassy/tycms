<template>
	<div>
		<div class="d-flex align-items-center mb-3">
			<h2 class="h5 mb-0">Paramètres</h2>
			<button type="button" class="btn btn-outline-secondary btn-sm ms-auto" @click="addParameter">
				<i class="fa-solid fa-plus me-1"></i>Ajouter
			</button>
		</div>

		<p v-if="!form.parameters.length" class="text-body-secondary">
			Aucun paramètre. Les widgets utilisent alors leurs valeurs de chart ou les
			valeurs par défaut des datasets.
		</p>

		<div v-for="(parameter, index) in form.parameters" :key="index" class="dashboard-parameter-card">
			<div class="row g-2">
				<div class="col-6">
					<label class="form-label">Nom technique</label>
					<input v-model="parameter.name" class="form-control form-control-sm font-monospace"
						placeholder="date_begin" maxlength="64">
					<div v-if="parameter.name.trim() === 'space_id'" class="form-text text-danger">
						`space_id` est réservé : le Space courant est injecté automatiquement.
					</div>
				</div>
				<div class="col-6">
					<label class="form-label">Libellé</label>
					<input v-model="parameter.label" class="form-control form-control-sm" maxlength="100">
				</div>
				<div class="col-6">
					<label class="form-label">Type</label>
					<select v-model="parameter.type" class="form-select form-select-sm">
						<option v-for="type in parameterTypes" :key="type.value" :value="type.value">
							{{ type.label }}
						</option>
					</select>
				</div>
				<div class="col-6">
					<label class="form-label">Valeur par défaut</label>
					<select v-if="parameter.type === 'boolean'" v-model="parameter.default"
						class="form-select form-select-sm">
						<option value="">Aucune</option>
						<option value="1">Oui</option>
						<option value="0">Non</option>
					</select>
					<input v-else-if="parameter.type === 'date'" v-model="parameter.default"
						type="date" class="form-control form-control-sm">
					<input v-else-if="parameter.type === 'datetime'" v-model="parameter.default"
						type="datetime-local" class="form-control form-control-sm">
					<input v-else-if="parameter.type === 'number'" v-model="parameter.default"
						type="number" step="any" class="form-control form-control-sm">
					<input v-else-if="parameter.type === 'list'" v-model="parameter.default"
						class="form-control form-control-sm" placeholder="a, b">
					<input v-else v-model="parameter.default" class="form-control form-control-sm">
				</div>
				<div v-if="parameter.type === 'select'" class="col-12">
					<label class="form-label">Choix (une ligne : valeur|libellé)</label>
					<textarea v-model="parameter.choicesText" class="form-control form-control-sm font-monospace"
						rows="3" placeholder="direct|Direct"></textarea>
				</div>
				<div class="col-12 text-end">
					<button type="button" class="btn btn-outline-danger btn-sm"
						@click="removeParameter(index)">Retirer</button>
				</div>
			</div>
		</div>

		<p class="form-text">
			Un paramètre de dashboard se mappe vers un paramètre du dataset dans chaque widget.
			Les types doivent être compatibles.
		</p>
	</div>
</template>

<script>
export default {
	props: {
		form: { type: Object, required: true },
	},
	data() {
		return {
			parameterTypes: [
				{ value: 'string', label: 'Texte' },
				{ value: 'number', label: 'Nombre' },
				{ value: 'boolean', label: 'Booléen' },
				{ value: 'date', label: 'Date' },
				{ value: 'datetime', label: 'Date et heure' },
				{ value: 'select', label: 'Liste fermée' },
				{ value: 'list', label: 'Liste de valeurs' },
			],
		}
	},
	methods: {
		addParameter() {
			this.form.parameters.push({
				name: '',
				label: '',
				type: 'string',
				default: '',
				choicesText: '',
			})
		},
		removeParameter(index) {
			const parameter = this.form.parameters[index]
			const name = String(parameter?.name ?? '').trim()
			this.form.parameters.splice(index, 1)

			if (name === '') return

			for (const widget of this.form.widgets) {
				for (const [target, source] of Object.entries(widget.bindings ?? {})) {
					if (source === name) delete widget.bindings[target]
				}
			}
		},
	},
}
</script>

<style scoped>
.dashboard-parameter-card {
	padding: .75rem;
	margin-bottom: .75rem;
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .5rem;
	background: var(--bs-tertiary-bg, #f8f9fb);
}

.form-label {
	font-size: .82rem;
	margin-bottom: .25rem;
}
</style>
