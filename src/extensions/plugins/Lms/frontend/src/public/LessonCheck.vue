<script>
import { hydrateProgress, isLessonValidated, lessonStatus, setLessonStatus } from './progressStore.js'
import { useUi } from '@tycms/api/v1'

/**
 * Coche de validation d'une leçon.
 *
 * Un clic lance une rotation puis affiche la coche ; une leçon déjà validée
 * n'est jamais renvoyée au serveur. Un visiteur non connecté garde sa coche
 * dans le navigateur.
 */
export default {
	setup() {
		return { ui: useUi() }
	},
	props: {
		lessonId: { type: Number, required: true },
		inline: { type: Boolean, default: false },
	},
	data: () => ({ processing: false }),
	computed: {
		status() {
			return lessonStatus(this.lessonId)
		},
		validated() {
			return isLessonValidated(this.lessonId)
		},
		modified() {
			return this.status === 2
		},
		icon() {
			if (this.validated) return 'fa-solid fa-circle-check'
			return 'fa-regular fa-circle-check'
		},
		label() {
			if (this.processing) return 'Enregistrement…'
			if (this.validated) return 'Retirer la validation de la leçon'
			return 'Marquer la leçon comme validée'
		},
	},
	mounted() {
		hydrateProgress()
	},
	methods: {
		async toggle() {
			// Un seul appel à la fois : la seconde coche attend la première.
			if (this.processing) return

			this.processing = true
			try {
				await setLessonStatus(this.ui.api, this.lessonId, this.validated ? 0 : 1)
			} catch (error) {
				console.error('Progression de la leçon impossible', error)
			} finally {
				this.processing = false
			}
		},
	},
}
</script>

<template>
	<button
		type="button"
		class="lms-check"
		:class="{ 'is-done': validated && !modified, 'is-updated': modified, 'lms-check-block': !inline }"
		:aria-label="label"
		:title="label"
		:aria-pressed="validated ? 'true' : 'false'"
		:disabled="processing"
		@click="toggle"
	>
		<i v-if="processing" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
		<i v-else :class="icon" aria-hidden="true"></i>
	</button>
</template>
