<template>
	<div>
		<LocalizedTextField v-if="type?.content_key === 'content'" v-model="question.content"
			label="Contenu" :mode="type.id === 'form.static.html' ? 'rich' : 'textarea'"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="20000" />

		<div v-if="question.type === 'form.static.heading'" class="mt-2">
			<label class="form-label" for="form-heading-level">Niveau</label>
			<select id="form-heading-level" v-model="question.config.level" class="form-select">
				<option value="h2">h2</option>
				<option value="h3">h3</option>
				<option value="h4">h4</option>
			</select>
		</div>

		<div v-if="question.type === 'form.static.separator'" class="mt-2">
			<label class="form-label" for="form-separator-spacing">Marge</label>
			<select id="form-separator-spacing" v-model="question.config.spacing" class="form-select">
				<option value="small">Petite</option>
				<option value="medium">Moyenne</option>
				<option value="large">Grande</option>
			</select>
		</div>

		<div v-if="question.type === 'form.static.video'" class="mt-2">
			<label class="form-label" for="form-video-url">Adresse de la vidéo</label>
			<input id="form-video-url" v-model.trim="question.config.url" type="url" maxlength="2048"
				class="form-control" placeholder="https://www.youtube.com/watch?v=… ou https://vimeo.com/…">
			<div class="form-text">
				Seuls les lecteurs YouTube et Vimeo sont acceptés. Aucun code d’intégration libre.
			</div>
		</div>

		<div v-if="question.type === 'form.static.spacer'" class="mt-2">
			<label class="form-label" for="form-spacer-height">Hauteur (pixels)</label>
			<input id="form-spacer-height" v-model.number="question.config.height" type="number" min="4" max="200"
				class="form-control">
			<div class="form-text">Entre 4 et 200 pixels.</div>
		</div>
	</div>
</template>

<script>
import LocalizedTextField from '../../../common/LocalizedTextField.vue'

export default {
	components: { LocalizedTextField },
	props: {
		question: { type: Object, required: true },
		type: { type: Object, default: null },
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
	},
	created() {
		// Les brouillons antérieurs peuvent porter une configuration vide.
		if (!this.question.config || Array.isArray(this.question.config)) this.question.config = {}

		for (const [key, value] of Object.entries(this.type?.default_config ?? {})) {
			if (this.question.config[key] === undefined) this.question.config[key] = value
		}
	},
}
</script>
