<template>
	<div class="user-form">
		<div v-if="unavailable" class="alert alert-warning" role="status">
			Ce formulaire n’est pas disponible.
		</div>

		<div v-else-if="submitted" class="alert alert-success" role="status">
			{{ message }}
		</div>

		<template v-else>
			<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

			<UserFormRenderer v-model="answers" :content="content" :errors="errors" :mode="mode" :busy="busy"
				:previous-label="previous_label" :next-label="next_label" @submit="submit" />
		</template>
	</div>
</template>

<script>
import UserFormRenderer from '../features/form/UserFormRenderer.vue'

export default {
	components: { UserFormRenderer },
	props: {
		content: { type: Object, default: () => ({ pages: [] }) },
		initial_answers: { type: Object, default: () => ({}) },
		token: { type: String, default: '' },
		mode: { type: String, default: 'create' },
		success_message: { type: String, default: '' },
		previous_label: { type: String, default: 'Précédent' },
		next_label: { type: String, default: 'Suivant' },
		unavailable: { type: Boolean, default: false },
	},
	data() {
		return {
			answers: JSON.parse(JSON.stringify(this.initial_answers)),
			errors: {},
			submitted: false,
			message: '',
			error: '',
			busy: false,
		}
	},
	methods: {
		async submit() {
			if (this.mode !== 'create' || this.busy || !this.token) return

			this.busy = true
			this.errors = {}
			this.error = ''

			try {
				const response = await this.api.post('/form/api/submissions', {
					token: this.token,
					answers: JSON.stringify(this.answers),
				})

				if (response?.submitted !== true) {
					this.errors = response?.errors ?? {}
					this.error = response?.message || 'La soumission n’a pas abouti.'
					return
				}

				this.message = response.message || this.success_message || ''
				this.submitted = true
			} catch (exception) {
				const data = exception.response?.data

				if (data?.errors && typeof data.errors === 'object') {
					this.errors = data.errors
				} else {
					this.error = data?.message || 'La soumission a échoué. Rechargez la page pour réessayer.'
				}
			} finally {
				this.busy = false
			}
		},
	},
}
</script>
