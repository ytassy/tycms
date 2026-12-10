<script>
import { completedPercent, hydrateProgress, hasUpdatedLessons, progressState } from './progressStore.js'

/**
 * Barre de progression d'un cours.
 *
 * Elle suit les coches de la page : valider une leçon met à jour le
 * pourcentage sans rechargement. La barre passe en ambre dès qu'une leçon
 * validée a changé depuis.
 */
export default {
	props: {
		lessonIds: { type: Array, required: true },
	},
	computed: {
		percent() {
			// La lecture d'une propriété réactive suffit à rafraîchir le rendu.
			return progressState.statuses ? completedPercent(this.lessonIds) : 0
		},
		updated() {
			return progressState.statuses ? hasUpdatedLessons() : false
		},
	},
	mounted() {
		hydrateProgress()
	},
}
</script>

<template>
	<div v-if="lessonIds.length" class="lms-progress" role="progressbar" :aria-valuenow="percent"
		aria-valuemin="0" aria-valuemax="100">
		<div class="lms-progress-bar" :class="{ 'is-updated': updated }" :style="{ width: percent + '%' }"></div>
		<span class="lms-progress-label">{{ percent }}%</span>
	</div>
</template>
