<template>
	<div>
		<div class="mb-2">
			<label class="form-label" for="form-technical-name">Nom</label>
			<input id="form-technical-name" v-model.trim="question.technical_name" class="form-control"
				maxlength="64" placeholder="question_1">
		</div>

		<LocalizedTextField v-model="question.label" label="Intitulé"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
		<LocalizedTextField v-model="question.help" label="Aide" mode="textarea"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="5000" />

		<div class="form-check mt-2">
			<input id="form-question-required" v-model="question.required" class="form-check-input" type="checkbox">
			<label class="form-check-label" for="form-question-required">Réponse obligatoire</label>
		</div>

		<div class="row g-2 mt-1">
			<div v-if="hasMaxLength" class="col-sm-4">
				<label class="form-label" for="form-max-length">Longueur maximale</label>
				<input id="form-max-length" v-model.number="question.config.max_length" type="number" min="1" class="form-control">
			</div>
			<div v-if="question.type === 'form.question.number'" class="col-sm-4">
				<label class="form-label" for="form-number-integer">Entier</label>
				<select id="form-number-integer" v-model="question.config.integer" class="form-select">
					<option :value="false">Non</option>
					<option :value="true">Oui</option>
				</select>
			</div>
		</div>

		<div v-if="hasOptions" class="mt-3">
			<h3 class="h6">Options</h3>
			<FormOptionsEditor :source="question.config.options_source" />
		</div>

		<FormElementOptionsInspector :question="question" :type="type" :locales="locales" :locale="locale"
			:space-id="spaceId" />
	</div>
</template>

<script>
import LocalizedTextField from '../../../common/LocalizedTextField.vue'
import FormElementOptionsInspector from './FormElementOptionsInspector.vue'
import FormOptionsEditor from './FormOptionsEditor.vue'

export default {
	components: { LocalizedTextField, FormElementOptionsInspector, FormOptionsEditor },
	props: {
		question: { type: Object, required: true },
		type: { type: Object, default: null },
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
	},
	computed: {
		hasMaxLength() {
			return Object.prototype.hasOwnProperty.call(this.question.config ?? {}, 'max_length')
		},
		hasOptions() {
			return (this.type?.max_options ?? 0) > 0
		},
	},
}
</script>
