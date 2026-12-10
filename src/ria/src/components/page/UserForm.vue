<template>
	<div class="user-form" :class="{ 'user-form--light-text': isLightText }" :style="containerStyle">
		<div v-if="unavailable" class="alert alert-warning" role="status">
			Ce formulaire n’est pas disponible.
		</div>

		<template v-else>
			<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

			<div v-if="submitted && safeMessage && afterSubmit.mode !== 'redirect'" class="alert alert-success"
				role="status" v-html="safeMessage"></div>

			<div v-if="submitted && automationMessage" class="alert" :class="automationAlertClass" role="status">
				{{ automationMessage }}
			</div>

			<UserFormRenderer v-if="!submitted || isReset" v-model="answers" :content="content" :errors="errors"
				:mode="mode" :busy="busy" :previous-label="previous_label" :next-label="next_label"
				:captcha="captcha" :captcha-proof="captchaProof" :captcha-reset-key="captchaResetKey"
				:locale="locale" :space-id="space_id" @submit="submit"
				@update:captcha="captchaProof = $event" />
		</template>
	</div>
</template>

<script>
import DOMPurify from 'dompurify'
import UserFormRenderer from '../features/form/UserFormRenderer.vue'

export default {
	components: { UserFormRenderer },
	props: {
		content: { type: Object, default: () => ({ pages: [] }) },
		initial_answers: { type: Object, default: () => ({}) },
		token: { type: String, default: '' },
		mode: { type: String, default: 'create' },
		locale: { type: String, default: 'fr' },
		space_id: { type: Number, default: 0 },
		captcha: { type: Object, default: null },
		success_message: { type: String, default: '' },
		previous_label: { type: String, default: 'Précédent' },
		next_label: { type: String, default: 'Suivant' },
		unavailable: { type: Boolean, default: false },
	},
	computed: {
		settings() { return this.content?.settings ?? {} },
		afterSubmit() { return this.settings.after_submit ?? { mode: 'message', redirect_path: '' } },
		isReset() { return this.afterSubmit.mode === 'reset' },
		isLightText() {
			return this.settings.background_text === 'light' && Boolean(this.settings.background_color)
		},
		safeMessage() { return DOMPurify.sanitize(this.message || this.success_message || '') },
		automationAlertClass() {
			const level = String(this.automationLevel || '').toUpperCase()

			if (level === 'ERROR' || level === 'DANGER') return 'alert-danger'
			if (level === 'WARNING') return 'alert-warning'
			if (level === 'INFO') return 'alert-info'
			return 'alert-success'
		},
		containerStyle() {
			const style = {}

			if (this.settings.max_width) {
				style.maxWidth = `${this.settings.max_width}px`
				style.margin = '0 auto'
			}

			if (this.settings.background_color) {
				style.backgroundColor = this.settings.background_color
				style.color = this.settings.background_text === 'light' ? '#ffffff' : '#212529'
				style.padding = '1.5rem'
				style.borderRadius = '.5rem'
			}

			return style
		},
	},
	data() {
		return {
			answers: JSON.parse(JSON.stringify(this.initial_answers)),
			errors: {},
			submitted: false,
			message: '',
			error: '',
			busy: false,
			captchaProof: null,
			captchaResetKey: 0,
			automationMessage: '',
			automationLevel: '',
		}
	},
	methods: {
		async submit() {
			if (this.mode !== 'create' || this.busy || !this.token) return

			// Le serveur refuse de toute façon ; ce contrôle évite une requête
			// inutile et affiche tout de suite l'attente à l'utilisateur.
			if (this.captcha && !this.captchaProof) {
				this.error = 'La vérification anti-robot n’est pas encore terminée.'
				return
			}

			this.busy = true
			this.errors = {}
			this.error = ''
			this.automationMessage = ''
			this.automationLevel = ''

			try {
				const payload = {
					token: this.token,
					answers: JSON.stringify(this.answers),
				}

				if (this.captchaProof) {
					payload.captcha_challenge_id = this.captchaProof.challenge_id
					payload.captcha_nonce = this.captchaProof.nonce
				}

				const response = await this.api.post('/form/api/submissions', payload)

				if (response?.submitted !== true) {
					this.errors = response?.errors ?? {}
					this.error = response?.message || 'La soumission n’a pas abouti.'
					return
				}

				// Une preuve consommée ne peut pas resservir : le formulaire
				// relancé en mode « reset » doit en obtenir une nouvelle.
				this.captchaProof = null
				if (this.isReset) this.captchaResetKey += 1
				this.message = response.message || this.success_message || ''
				this.submitted = true

				// La réponse reste valide même si le scénario échoue : l'erreur
				// est affichée à côté de la confirmation.
				if (response.automation?.status === 'failed') {
					this.error = response.automation.message || 'Le scénario de soumission a échoué.'
				} else if (response.automation?.show && response.automation.message) {
					this.automationMessage = String(response.automation.message)
					this.automationLevel = String(response.automation.level || 'INFO')
				}

				if (this.afterSubmit.mode === 'redirect' && this.afterSubmit.redirect_path) {
					window.location.assign(this.afterSubmit.redirect_path)
					return
				}

				if (this.isReset) {
					this.answers = JSON.parse(JSON.stringify(this.initial_answers))
				}
			} catch (exception) {
				const data = exception.response?.data

				if (data?.code === 'captcha_invalid' || data?.code === 'captcha_required') {
					this.resetCaptcha()
					this.error = 'La vérification anti-robot a expiré. Elle a été relancée.'
				} else if (data?.errors && typeof data.errors === 'object') {
					this.errors = data.errors
				} else {
					this.error = data?.message || 'La soumission a échoué. Rechargez la page pour réessayer.'
				}
			} finally {
				this.busy = false
			}
		},
		resetCaptcha() {
			this.captchaProof = null
			this.captchaResetKey += 1
		},
	},}
</script>

<style scoped>
.user-form--light-text :deep(.h1),
.user-form--light-text :deep(.h2),
.user-form--light-text :deep(.h3),
.user-form--light-text :deep(.h4),
.user-form--light-text :deep(.h5),
.user-form--light-text :deep(.form-label),
.user-form--light-text :deep(.user-form-text),
.user-form--light-text :deep(.user-form-rich-text) {
	color: inherit !important;
}

.user-form--light-text :deep(.form-text) {
	color: inherit !important;
	opacity: .8;
}
</style>
