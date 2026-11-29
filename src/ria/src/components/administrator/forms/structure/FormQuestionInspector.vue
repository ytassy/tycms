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

		<!-- Date et heure : un seul type, trois modes et des bornes du même mode. -->
		<div v-if="question.type === 'form.question.datetime'" class="row g-2 mt-1">
			<div class="col-sm-4">
				<label class="form-label" for="form-datetime-mode">Mode</label>
				<select id="form-datetime-mode" v-model="question.config.mode" class="form-select">
					<option value="date">Date</option>
					<option value="time">Heure</option>
					<option value="datetime">Date et heure</option>
				</select>
			</div>
			<div class="col-sm-4">
				<label class="form-label" for="form-datetime-min">Minimum</label>
				<input id="form-datetime-min" v-model.trim="question.config.min" class="form-control"
					:placeholder="datetimePlaceholder">
			</div>
			<div class="col-sm-4">
				<label class="form-label" for="form-datetime-max">Maximum</label>
				<input id="form-datetime-max" v-model.trim="question.config.max" class="form-control"
					:placeholder="datetimePlaceholder">
			</div>
		</div>

		<div v-if="question.type === 'form.question.color'" class="form-check mt-2">
			<input id="form-color-alpha" v-model="question.config.allowAlpha" class="form-check-input" type="checkbox">
			<label class="form-check-label" for="form-color-alpha">Autoriser la transparence</label>
		</div>

		<div v-if="question.type === 'form.question.legal'" class="mt-2">
			<LocalizedTextField v-model="question.config.text" label="Texte du consentement" mode="textarea"
				:locales="locales" :locale="locale" :space-id="spaceId" :max-length="20000" />
		</div>

		<div v-if="question.type === 'form.question.rating'" class="mt-2">
			<label class="form-label" for="form-rating-max">Nombre maximal d’étoiles</label>
			<input id="form-rating-max" v-model.number="question.config.max" type="number" min="3" max="10"
				class="form-control">
		</div>

		<div v-if="question.type === 'form.question.slider'" class="row g-2 mt-1">
			<div class="col-sm-4">
				<label class="form-label" for="form-slider-min">Minimum</label>
				<input id="form-slider-min" v-model.number="question.config.min" type="number" step="any" class="form-control">
			</div>
			<div class="col-sm-4">
				<label class="form-label" for="form-slider-max">Maximum</label>
				<input id="form-slider-max" v-model.number="question.config.max" type="number" step="any" class="form-control">
			</div>
			<div class="col-sm-4">
				<label class="form-label" for="form-slider-step">Pas</label>
				<input id="form-slider-step" v-model.number="question.config.step" type="number" min="0" step="any"
					class="form-control">
			</div>
		</div>

		<!-- Champ caché : la valeur du navigateur n'est jamais utilisée. -->
		<div v-if="question.type === 'form.question.hidden'" class="mt-2">
			<label class="form-label" for="form-hidden-source">Source de la valeur</label>
			<select id="form-hidden-source" v-model="question.config.source" class="form-select">
				<option value="fixed">Valeur fixe</option>
				<option value="context">Contexte fourni par l’hôte</option>
				<option value="controlled">Calculée par une règle</option>
			</select>

			<div v-if="question.config.source === 'fixed'" class="mt-2">
				<label class="form-label" for="form-hidden-value">Valeur fixe</label>
				<input id="form-hidden-value" v-model="question.config.value" class="form-control" maxlength="2048">
			</div>

			<div v-if="question.config.source === 'context'" class="mt-2">
				<label class="form-label" for="form-hidden-key">Clé de contexte</label>
				<input id="form-hidden-key" v-model.trim="question.config.key" class="form-control"
					maxlength="64" pattern="[a-z][a-z0-9_]{0,63}" placeholder="campaign">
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
		datetimePlaceholder() {
			return {
				date: 'AAAA-MM-JJ',
				time: 'HH:MM:SS',
				datetime: 'AAAA-MM-JJTHH:MM:SSZ',
			}[this.question.config?.mode] ?? 'AAAA-MM-JJ'
		},
	},
	created() {
		// Les brouillons antérieurs peuvent manquer une clé de configuration :
		// on complète avec le défaut annoncé par le catalogue, sans écraser.
		if (!this.question.config || Array.isArray(this.question.config)) this.question.config = {}

		for (const [key, value] of Object.entries(this.type?.default_config ?? {})) {
			if (this.question.config[key] === undefined) this.question.config[key] = value
		}
	},
}
</script>
