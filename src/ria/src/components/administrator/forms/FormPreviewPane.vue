<template>
	<div class="form-editor-preview">
		<div class="form-preview-canvas" :class="{ 'form-preview-canvas--inverted': isLightText }"
			:style="canvasStyle">
			<div class="alert alert-info py-1 px-2 small mb-2" role="status">
				Aperçu : les conditions ne sont pas appliquées.
			</div>
			<UserFormRenderer :key="previewKey" :content="projected" v-model="answers" mode="preview"
				:conditions-enabled="false" :preview-selected-id="previewSelectedId"
				@select="$emit('select', $event)" />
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
		isLightText() {
			return this.content?.settings?.background_text === 'light'
				&& Boolean(this.content?.settings?.background_color)
		},
		canvasStyle() {
			const settings = this.content?.settings ?? {}
			const style = {}

			if (settings.max_width) style.maxWidth = `${settings.max_width}px`

			if (settings.background_color) {
				style.backgroundColor = settings.background_color
				style.color = settings.background_text === 'light' ? '#ffffff' : '#212529'
			}

			return style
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
.form-preview-canvas--inverted :deep(.h1),
.form-preview-canvas--inverted :deep(.h2),
.form-preview-canvas--inverted :deep(.h3),
.form-preview-canvas--inverted :deep(.h4),
.form-preview-canvas--inverted :deep(.h5),
.form-preview-canvas--inverted :deep(.form-label),
.form-preview-canvas--inverted :deep(.user-form-text),
.form-preview-canvas--inverted :deep(.user-form-rich-text) {
	color: inherit !important;
}

.form-preview-canvas--inverted :deep(.form-text) {
	color: inherit !important;
	opacity: .8;
}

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
