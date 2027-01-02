<template>
	<div class="markdown-editor">
		<div v-if="showLimitAlert" class="alert py-2 mb-2" :class="overLimit ? 'alert-danger' : 'alert-warning'" role="status">
			<strong>Markdown :</strong>
			{{ byteCount.toLocaleString('fr-FR') }} / {{ effectiveMaxBytes.toLocaleString('fr-FR') }} octets
			({{ usagePercent }} %).
			<span v-if="overLimit">La taille maximale est dépassée : le contenu ne pourra pas être enregistré.</span>
			<span v-else>Vous approchez de la taille maximale.</span>
		</div>
		<MdEditor
			:model-value="modelValue"
			:language="'fr'"
			:theme="theme"
			:toolbars="toolbars"
			:preview="true"
			:scroll-auto="true"
			:preview-component="previewComponent"
			:no-mermaid="true"
			:no-katex="true"
			:no-highlight="true"
			:no-prettier="true"
			:no-echarts="true"
			:sanitize="sanitizeHtml"
			:placeholder="placeholder"
			:read-only="disabled"
			:style="{ height: height }"
			@update:model-value="$emit('update:modelValue', $event)"
			@on-upload-img="openMediaPicker"
		/>
		<MediaPicker :visible="mediaPickerVisible" :space-id="mediaSpaceId" @select="insertSelectedMedia" @close="closeMediaPicker" />
	</div>
</template>

<script>
import { computed, defineComponent, h, inject, provide } from 'vue'
import { MdEditor, config } from 'md-editor-v3'
import 'md-editor-v3/lib/style.css'
import DOMPurify from 'dompurify'
import screenfull from 'screenfull'
import MediaPicker from '../MediaPicker.vue'
import MarkdownPreview from './MarkdownPreview.vue'
import { frenchMarkdownLanguage } from './markdownLanguage.js'
import { useApplication } from '../../../application/context.js'

config({
	// Par défaut md-editor-v3 charge ces dépendances depuis unpkg, bloqué par la
	// CSP de l’administration. La médiathèque du site remplace le cropper ; les
	// autres fonctions sont désactivées explicitement ci-dessous.
	editorExtensions: { cropper: { instance: {} }, screenfull: { instance: screenfull } },
	editorConfig: { languageUserDefined: { fr: frenchMarkdownLanguage }, zIndex: 1100 },
})

const DEFAULT_MAX_BYTES = 2_000_000
const DEFAULT_WARN_PERCENT = 80

export default {
	components: { MdEditor, MediaPicker },
	props: {
		modelValue: { type: String, default: '' },
		disabled: { type: Boolean, default: false },
		mediaSpaceId: { type: [Number, String], default: null },
		previewMermaid: { type: Boolean, default: false },
		maxBytes: { type: Number, default: null },
		warnAtPercent: { type: Number, default: null },
		height: { type: String, default: 'min(80vh, 900px)' },
		theme: { type: String, default: 'light' },
		placeholder: { type: String, default: 'Écrivez en Markdown…' },
	},
	emits: ['update:modelValue'],
	setup(props) {
		provide('markdownEditorSource', computed(() => props.modelValue))
		return { application: useApplication() }
	},
	data() {
		return {
			mediaPickerVisible: false,
			pendingUpload: null,
			toolbars: [
				'bold', 'italic', 'strikeThrough', 'title',
				'unorderedList', 'orderedList', 'quote',
				'codeRow', 'code', 'link', 'image', 'table',
				'preview', 'fullscreen',
			],
		}
	},
	computed: {
		effectiveMaxBytes() {
			return Number(this.maxBytes) > 0
				? Number(this.maxBytes)
				: (Number(this.application.conf.getMarkdown().maxInputBytes) || DEFAULT_MAX_BYTES)
		},
		effectiveWarnPercent() {
			const value = Number(this.warnAtPercent)
			return value > 0 && value < 100
				? value
				: (Number(this.application.conf.getMarkdown().warnAtPercent) || DEFAULT_WARN_PERCENT)
		},
		byteCount() {
			return new TextEncoder().encode(this.modelValue ?? '').length
		},
		usagePercent() {
			return this.effectiveMaxBytes > 0
				? Math.round((this.byteCount / this.effectiveMaxBytes) * 100)
				: 0
		},
		overLimit() { return this.byteCount > this.effectiveMaxBytes },
		showLimitAlert() { return this.usagePercent >= this.effectiveWarnPercent },
		canSelectMedia() {
			return Boolean(this.mediaSpaceId && (
				this.application.acl.hasGlobalPermission('MEDIA_READ', this.mediaSpaceId)
				|| this.application.acl.hasGlobalPermission('MEDIA_CRUD', this.mediaSpaceId)
			))
		},
		previewComponent() {
			const previewMermaid = this.previewMermaid
			return defineComponent({
				name: 'MarkdownPreviewBridge',
				inheritAttrs: false,
				props: {
					html: { type: String, default: '' },
					id: { type: String, default: null },
					class: { type: [String, Array, Object], default: '' },
				},
				setup(props) {
					const source = inject('markdownEditorSource', null)
					return () => h(MarkdownPreview, {
						html: props.html,
						id: props.id,
						class: props.class,
						previewMermaid,
						source: source?.value ?? '',
					})
				},
			})
		},
	},
	methods: {
		sanitizeHtml(html) {
			return DOMPurify.sanitize(html, {
				ALLOWED_TAGS: [
					'a', 'b', 'blockquote', 'br', 'code', 'del', 'em', 'figcaption', 'figure',
					'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'li', 'ol', 'p', 'pre',
					's', 'small', 'span', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot',
					'th', 'thead', 'tr', 'u', 'ul',
				],
				ALLOWED_ATTR: [
					'alt', 'align', 'class', 'colspan', 'height', 'href', 'id', 'loading', 'rel',
					'rowspan', 'src', 'start', 'target', 'title', 'width',
				],
				ALLOW_DATA_ATTR: false,
			})
		},
		openMediaPicker(_files, callback) {
			if (!this.canSelectMedia) {
				callback([])
				return
			}
			this.pendingUpload = callback
			this.mediaPickerVisible = true
		},
		insertSelectedMedia(entry) {
			const callback = this.pendingUpload
			this.mediaPickerVisible = false
			this.pendingUpload = null
			if (!callback || entry?.type !== 'file' || typeof entry.url !== 'string' || !entry.url.startsWith('/medias/')) {
				callback?.([])
				return
			}
			callback([{ url: entry.url, alt: entry.name ?? 'Média', title: entry.name ?? 'Média' }])
		},
		closeMediaPicker() {
			const callback = this.pendingUpload
			this.mediaPickerVisible = false
			this.pendingUpload = null
			callback?.([])
		},
	},
}
</script>

<style scoped>
.markdown-editor :deep(.md-editor) {
	border-color: var(--bs-border-color);
}

/*
 * Le preview md-editor applique ses propres styles typographiques aux
 * foreignObject Mermaid. On rétablit la métrique attendue par le diagramme
 * pour que les labels ne soient pas rognés par les nœuds.
 */
.markdown-editor :deep(.md-editor-preview .tytools-mermaid) {
	font-size: 14px;
	line-height: 1.2;
}

.markdown-editor :deep(.md-editor-preview .tytools-mermaid foreignObject div) {
	font-size: 14px !important;
	line-height: 1.2 !important;
}

/*
 * Le thème Markdown applique `div.default-theme p { line-height: 1.6;
 * margin: .5rem 0 }` à tous les <p>, y compris les labels HTML Mermaid placés
 * dans les foreignObject. Ce margin et ce line-height débordent des nœuds.
 */
.markdown-editor :deep(.md-editor-preview .tytools-mermaid p),
.markdown-editor :deep(.md-editor-preview .tytools-mermaid foreignObject p) {
	margin: 0 !important;
	line-height: 1.2 !important;
}
</style>
