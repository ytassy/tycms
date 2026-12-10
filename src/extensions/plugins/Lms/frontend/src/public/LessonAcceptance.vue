<script>
/**
 * Acceptation des leçons préalables.
 *
 * Le serveur relit la liste des prérequis : le navigateur n'envoie que
 * l'identifiant de la leçon. La page se recharge une fois l'acceptation
 * enregistrée pour révéler le contenu.
 */
export default {
	props: {
		lessonId: { type: Number, required: true },
	},
	data: () => ({ accepted: false, processing: false, error: '' }),
	methods: {
		async submit() {
			if (!this.accepted || this.processing) return

			this.processing = true
			this.error = ''

			try {
				await this.api.post('/lms/api/lesson/acceptance', { lesson_id: this.lessonId })
				window.location.reload()
			} catch (exception) {
				this.error = exception?.response?.data?.message ?? 'L’acceptation n’a pas pu être enregistrée.'
				this.processing = false
			}
		},
	},
}
</script>

<template>
	<div>
		<div class="form-check mb-3">
			<input id="lms-acceptance-check" v-model="accepted" class="form-check-input" type="checkbox">
			<label class="form-check-label" for="lms-acceptance-check">J’ai lu et j’accepte ce contenu préalable.</label>
		</div>

		<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

		<button type="button" class="btn btn-primary" :disabled="!accepted || processing" @click="submit">
			<i v-if="processing" class="fa-solid fa-spinner fa-spin me-1" aria-hidden="true"></i>
			Accepter et continuer
		</button>
	</div>
</template>
