<template>
	<div>
		<LocalizedTextField v-model="question.config.label" label="Libellé du bouton"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />

		<div class="mt-2">
			<label class="form-label" for="form-submit-variant">Variante</label>
			<select id="form-submit-variant" v-model="question.config.variant" class="form-select">
				<option value="primary">Principale</option>
				<option value="secondary">Secondaire</option>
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
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
	},
}
</script>
