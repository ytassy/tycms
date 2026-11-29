<template>
	<div>
		<h2 class="h5">Paramètres généraux</h2>

		<div class="mb-3">
			<label class="form-label" for="form-admin-title">Titre d’administration</label>
			<input id="form-admin-title" class="form-control" maxlength="255" :value="adminTitle"
				@input="$emit('update:admin-title', $event.target.value)">
		</div>

		<div class="form-check mb-2">
			<input id="form-require-auth" v-model="settings.require_authentication" class="form-check-input"
				type="checkbox" @change="onAuthenticationChange">
			<label class="form-check-label" for="form-require-auth">Authentification requise</label>
		</div>
		<div class="form-check mb-3">
			<input id="form-one-response" v-model="settings.one_response_per_user" class="form-check-input"
				type="checkbox" :disabled="!settings.require_authentication">
			<label class="form-check-label" for="form-one-response">Une réponse par compte</label>
		</div>

		<div class="mb-3">
			<label class="form-label" for="form-max-width">Largeur maximale</label>
			<input id="form-max-width" v-model.number="maxWidth" type="number" min="320" max="1600"
				class="form-control" placeholder="Pleine largeur">
			<div class="form-text">En pixels, entre 320 et 1600. Vide pour la pleine largeur.</div>
		</div>

		<div class="form-check mb-2">
			<input id="form-background-enabled" v-model="hasBackground" class="form-check-input" type="checkbox">
			<label class="form-check-label" for="form-background-enabled">Couleur de fond personnalisée</label>
		</div>
		<ColorInput v-if="hasBackground" id="form-background-color"
			:model-value="settings.background_color || '#ffffff'" :allow-alpha="false"
			@update:model-value="settings.background_color = $event" />

		<div v-if="hasBackground" class="mb-2 mt-2">
			<label class="form-label" for="form-background-text">Couleur du texte</label>
			<select id="form-background-text" v-model="settings.background_text" class="form-select">
				<option value="dark">Texte foncé (fond clair)</option>
				<option value="light">Texte clair (fond sombre)</option>
			</select>
		</div>

		<LocalizedTextField v-model="settings.success_message" label="Message de succès" mode="rich"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="2000" />

		<div class="border-top mt-3 pt-2">
			<h3 class="h6">Après soumission</h3>

			<div class="mb-2">
				<label class="form-label" for="form-after-submit">Comportement</label>
				<select id="form-after-submit" v-model="settings.after_submit.mode" class="form-select"
					@change="onAfterSubmitModeChange">
					<option value="message">Afficher le message et masquer le formulaire</option>
					<option value="reset">Afficher le message et vider les champs</option>
					<option value="redirect">Rediriger vers une page</option>
				</select>
			</div>

			<div v-if="settings.after_submit.mode === 'redirect'" class="mb-2">
				<label class="form-label" for="form-redirect-path">Chemin de destination</label>
				<input id="form-redirect-path" v-model.trim="settings.after_submit.redirect_path"
					class="form-control" maxlength="2048" placeholder="/merci">
				<div class="form-text">Chemin interne du site, commençant par /. Aucun domaine externe.</div>
			</div>
		</div>
		<LocalizedTextField v-model="settings.previous_label" label="Libellé « Précédent »"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
		<LocalizedTextField v-model="settings.next_label" label="Libellé « Suivant »"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
	</div>
</template>

<script>
import ColorInput from '../../../common/ColorInput.vue'
import LocalizedTextField from '../../../common/LocalizedTextField.vue'

export default {
	components: { ColorInput, LocalizedTextField },
	props: {
		settings: { type: Object, required: true },
		adminTitle: { type: String, default: '' },
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
	},
	emits: ['update:admin-title'],
	computed: {
		maxWidth: {
			get() { return this.settings.max_width ?? '' },
			set(value) { this.settings.max_width = value === '' || value === null ? null : Number(value) },
		},
		hasBackground: {
			get() { return typeof this.settings.background_color === 'string' && this.settings.background_color !== '' },
			set(value) {
				this.settings.background_color = value ? '#ffffff' : null
				if (value && !this.settings.background_text) this.settings.background_text = 'dark'
			},
		},
	},
	created() {
		// Les contenus antérieurs n'ont pas encore ce bloc : on applique le défaut.
		if (!this.settings.after_submit) {
			this.settings.after_submit = { mode: 'message', redirect_path: '' }
		}

		if (!this.settings.background_text) this.settings.background_text = 'dark'
	},
	methods: {
		onAfterSubmitModeChange() {
			if (this.settings.after_submit.mode !== 'redirect') this.settings.after_submit.redirect_path = ''
		},
		// La cardinalité par compte exige une session authentifiée.
		onAuthenticationChange() {
			if (!this.settings.require_authentication) this.settings.one_response_per_user = false
		},
	},
}
</script>
