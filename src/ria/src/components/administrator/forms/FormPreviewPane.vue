<template>
	<div class="form-editor-preview">
		<div class="form-preview-canvas">
			<UserFormRenderer :key="previewKey" :content="projected" v-model="answers" mode="preview"
				:preview-selected-id="previewSelectedId" @select="$emit('select', $event)" />
		</div>
	</div>
</template>

<script>
import UserFormRenderer from '../../features/form/UserFormRenderer.vue'
import { initialPreviewAnswers, projectPreviewContent } from '../../features/form/previewProjection.js'

export default {
	components: { UserFormRenderer },
	emits: ['select'],
	props: {
		content: { type: Object, required: true },
		locale: { type: String, default: 'fr' },
		previewSelectedId: { type: String, default: null },
	},
	data() {
		return { answers: initialPreviewAnswers(this.content) }
	},
	computed: {
		// Les clés LG_ restent brutes : la preview locale ne les résout pas.
		projected() {
			return projectPreviewContent(this.content, this.locale)
		},
		previewKey() {
			return (this.content?.pages ?? []).map(page => page.id).join('|')
		},
	},
	watch: {
		content: {
			deep: true,
			handler() { this.mergeDefaults() },
		},
	},
	methods: {
		/** Ajoute les valeurs par défaut des nouvelles questions sans écraser la saisie. */
		mergeDefaults() {
			const defaults = initialPreviewAnswers(this.content)
			let changed = false

			for (const [questionId, value] of Object.entries(defaults)) {
				if (!(questionId in this.answers)) {
					this.answers[questionId] = value
					changed = true
				}
			}

			if (changed) this.answers = { ...this.answers }
		},
	},
}
</script>

<style scoped>
.form-editor-preview { padding: 1rem; }

.form-preview-canvas {
	max-width: 860px;
	margin: 0 auto;
	padding: 1.5rem;
	background: var(--bs-body-bg, #fff);
	border-radius: .5rem;
	box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
}
</style>
