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
}
</script>
