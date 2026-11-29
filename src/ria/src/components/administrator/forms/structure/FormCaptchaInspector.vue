<template>
	<div>
		<div class="mt-2">
			<label class="form-label" for="form-captcha-provider">Fournisseur</label>
			<select id="form-captcha-provider" v-model="question.config.provider" class="form-select">
				<option value="pow">Preuve de travail (PoW)</option>
			</select>
			<p class="form-text mb-0">
				Le challenge est créé et vérifié par Core avant l’enregistrement de la soumission.
				Aucune réponse n’est associée à cet élément.
			</p>
		</div>
	</div>
</template>

<script>
export default {
	props: {
		question: { type: Object, required: true },
	},
	created() {
		if (!this.question.config || Array.isArray(this.question.config)) this.question.config = {}
		if (this.question.config.provider === undefined) this.question.config.provider = 'pow'
	},
	watch: {
		question: {
			immediate: true,
			handler(question) {
				if (question?.config && !Array.isArray(question.config)
					&& question.config.provider === undefined) {
					question.config.provider = 'pow'
				}
			},
		},
	},
}
</script>
