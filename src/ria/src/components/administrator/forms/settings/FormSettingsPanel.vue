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

		<LocalizedTextField v-model="settings.success_message" label="Message de succès" mode="textarea"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="2000" />
		<LocalizedTextField v-model="settings.previous_label" label="Libellé « Précédent »"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
		<LocalizedTextField v-model="settings.next_label" label="Libellé « Suivant »"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
	</div>
</template>

<script>
import LocalizedTextField from '../../../common/LocalizedTextField.vue'

export default {
	components: { LocalizedTextField },
	props: {
		settings: { type: Object, required: true },
		adminTitle: { type: String, default: '' },
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
	},
	emits: ['update:admin-title'],
	methods: {
		// La cardinalité par compte exige une session authentifiée.
		onAuthenticationChange() {
			if (!this.settings.require_authentication) this.settings.one_response_per_user = false
		},
	},
}
</script>
