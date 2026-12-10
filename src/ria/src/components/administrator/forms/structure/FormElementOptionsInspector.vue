<template>
	<div v-if="hasAny" class="border-top mt-3 pt-2">
		<h3 class="h6">Options</h3>

		<div v-if="has('cols')" class="mb-2">
			<label class="form-label" for="form-ui-cols">Largeur (colonnes)</label>
			<select id="form-ui-cols" v-model.number="question.ui.cols" class="form-select">
				<option v-for="n in 12" :key="n" :value="n">{{ n }} / 12</option>
			</select>
		</div>

		<div v-if="has('size')" class="mb-2">
			<label class="form-label" for="form-ui-size">Taille</label>
			<select id="form-ui-size" v-model="question.ui.size" class="form-select">
				<option value="sm">Petit</option>
				<option value="normal">Normal</option>
				<option value="lg">Grand</option>
			</select>
		</div>

		<div v-if="has('layout')" class="mb-2">
			<label class="form-label" for="form-ui-layout">Disposition</label>
			<select id="form-ui-layout" v-model="question.ui.layout" class="form-select">
				<option value="stacked">Empilé</option>
				<option value="inline">En ligne</option>
				<option value="columns_2">2 colonnes</option>
				<option value="columns_3">3 colonnes</option>
			</select>
		</div>

		<div v-if="has('rows')" class="mb-2">
			<label class="form-label" for="form-ui-rows">Lignes</label>
			<input id="form-ui-rows" v-model.number="question.ui.rows" type="number" min="2" max="20" class="form-control">
		</div>

		<LocalizedTextField v-if="has('placeholder')" v-model="question.ui.placeholder" label="Texte d’invite"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="255" />

		<div v-if="has('css_class')" class="mb-2">
			<label class="form-label" for="form-ui-css">Classe CSS</label>
			<input id="form-ui-css" v-model.trim="question.ui.css_class" class="form-control" maxlength="64"
				placeholder="ma-classe">
			<div class="form-text">Une classe du thème, sans point ni espace.</div>
		</div>
	</div>
</template>

<script>
import LocalizedTextField from '../../../common/LocalizedTextField.vue'

const DEFAULTS = { cols: 12, size: 'normal', rows: 4, layout: 'stacked', css_class: '', placeholder: '' }
const KEYS = ['cols', 'size', 'rows', 'layout', 'placeholder', 'css_class']

export default {
	components: { LocalizedTextField },
	props: {
		question: { type: Object, required: true },
		type: { type: Object, default: null },
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
	},
	computed: {
		hasAny() { return KEYS.some(key => this.has(key)) },
	},
	created() {
		// Les documents antérieurs peuvent porter `ui: []` : on repart d'un objet.
		if (!this.question.ui || Array.isArray(this.question.ui)) this.question.ui = {}

		for (const key of KEYS) {
			if (this.has(key) && this.question.ui[key] === undefined) this.question.ui[key] = DEFAULTS[key]
		}
	},
	methods: {
		has(key) {
			return Array.isArray(this.type?.ui_keys) && this.type.ui_keys.includes(key)
		},
	},
}
</script>
