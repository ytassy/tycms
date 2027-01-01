<script>
import { useUi } from '@tycms/api/v1'

/**
 * Acceptation de la leçon courante depuis son propre contenu.
 *
 * Le serveur vérifie l'accès et calcule l'empreinte du contenu ; le
 * navigateur n'envoie que l'identifiant de la leçon.
 */
export default {
	setup() {
		return { ui: useUi() }
	},
	props: {
		lessonId: { type: Number, required: true },
		buttonClass: { type: String, default: 'btn btn-primary' },
		buttonText: { type: String, default: "J’accepte" },
		checkboxLabel: { type: String, default: '' },
	},
	data() {
		return {
			accepted: this.checkboxLabel === '',
			processing: false,
			error: '',
			checkboxId: 'lms-accept-self-' + Math.random().toString(36).slice(2),
		}
	},
	methods: {
		async submit() {
			if (!this.accepted || this.processing) return

			this.processing = true
			this.error = ''

			try {
				await this.ui.api.post('/lms/api/lesson/accept-self', { lesson_id: this.lessonId })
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
		<div v-if="checkboxLabel" class="form-check mb-3">
			<input :id="checkboxId" v-model="accepted" class="form-check-input" type="checkbox">
			<label class="form-check-label" :for="checkboxId">{{ checkboxLabel }}</label>
		</div>

		<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

		<button type="button" :class="buttonClass" :disabled="!accepted || processing" @click="submit">
			<i v-if="processing" class="fa-solid fa-spinner fa-spin me-1" aria-hidden="true"></i>
			{{ buttonText }}
		</button>
	</div>
</template>
