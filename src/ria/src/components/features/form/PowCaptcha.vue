<template>
	<div class="user-form-captcha" role="group" aria-label="Vérification anti-robot">
		<p v-if="preview" class="form-text mb-0">
			Aperçu : la preuve de travail sera calculée au moment de la soumission.
		</p>

		<div v-else-if="status === 'solved'" class="text-success small" role="status">
			<i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>
			Vérification anti-robot terminée.
		</div>

		<div v-else-if="status === 'error'" class="text-danger small">
			<p class="mb-1" role="alert">{{ errorMessage }}</p>
			<button type="button" class="btn btn-sm btn-outline-secondary" :disabled="disabled" @click="start">
				Réessayer
			</button>
		</div>

		<div v-else class="d-flex align-items-center gap-2 text-body-secondary small" aria-live="polite">
			<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
			<span>{{ status === 'requesting' ? 'Préparation de la vérification…' : 'Calcul de la preuve anti-robot…' }}</span>
		</div>
	</div>
</template>

<script>
// Worker inline en build. En DEV, Vite sert encore le Worker depuis son propre
// origin (localhost:3000) : le navigateur le refuse depuis la page PHP. Un
// repli synchrone, lancé après peinture de l'interface, garde le captcha
// utilisable dans cet environnement de développement uniquement.
import PowWorker from './pow.worker.js?worker&inline'
import { findNonce } from './powProof.js'

export default {
	props: {
		purpose: { type: String, default: '' },
		context: { type: Object, default: null },
		modelValue: { type: Object, default: null },
		preview: { type: Boolean, default: false },
		disabled: { type: Boolean, default: false },
		resetKey: { type: Number, default: 0 },
	},
	emits: ['update:modelValue'],
	data() {
		return {
			status: 'idle',
			errorMessage: '',
			worker: null,
			requestId: 0,
		}
	},
	watch: {
		resetKey() {
			this.start()
		},
	},
	mounted() {
		this.start()
	},
	beforeUnmount() {
		this.stopWorker()
	},
	methods: {
		stopWorker() {
			this.requestId += 1
			if (this.worker) {
				this.worker.terminate()
				this.worker = null
			}
		},
		async start() {
			this.stopWorker()
			this.$emit('update:modelValue', null)

			if (this.preview) {
				this.status = 'preview'
				return
			}

			// L'aperçu ne doit jamais créer de challenge : la route n'est
			// appelée que pour une page publique réellement soumise.
			if (!this.purpose || !this.context) {
				this.status = 'error'
				this.errorMessage = 'La vérification anti-robot n’est pas disponible.'
				return
			}

			const requestId = this.requestId
			this.status = 'requesting'
			this.errorMessage = ''

			try {
				const challenge = await this.api.post('/core/api/captcha/pow/challenge', {
					purpose: this.purpose,
					context: this.context,
				})

				if (requestId !== this.requestId) return

				if (!challenge?.challenge || !challenge?.id || !Number.isInteger(challenge?.difficulty)) {
					throw new Error('invalid_challenge')
				}

				this.solve(challenge, requestId)
			} catch (exception) {
				if (requestId !== this.requestId) return
				this.status = 'error'
				this.errorMessage = exception.response?.data?.message
					|| 'Impossible de préparer la vérification anti-robot.'
			}
		},
		solve(challenge, requestId) {
			this.status = 'working'

			let fallbackStarted = false

			const complete = nonce => {
				if (requestId !== this.requestId) return
				this.stopWorker()
				this.status = 'solved'
				this.$emit('update:modelValue', {
					challenge_id: challenge.id,
					nonce,
				})
			}

			const fail = () => {
				if (requestId !== this.requestId) return
				this.stopWorker()
				this.status = 'error'
				this.errorMessage = 'La vérification anti-robot a échoué.'
			}

			// Mode dégradé : si le Worker ne peut pas être créé (origine Vite
			// différente en DEV) ou échoue au chargement, le calcul se fait
			// après un tour de boucle pour laisser l'interface se peindre.
			const fallback = () => {
				if (fallbackStarted || requestId !== this.requestId) return
				fallbackStarted = true

				setTimeout(() => {
					if (requestId !== this.requestId) return

					try {
						complete(findNonce(challenge.challenge, challenge.difficulty))
					} catch {
						fail()
					}
				}, 0)
			}

			try {
				const worker = new PowWorker()
				this.worker = worker

				worker.onmessage = event => {
					if (requestId !== this.requestId) return

					if (!event.data?.nonce) {
						fallback()
						return
					}

					complete(event.data.nonce)
				}

				worker.onerror = fallback

				worker.postMessage({
					challenge: challenge.challenge,
					difficulty: challenge.difficulty,
				})
			} catch {
				fallback()
			}
		},
	},
}
</script>
