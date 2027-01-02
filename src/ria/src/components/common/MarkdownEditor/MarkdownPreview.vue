<template>
	<ShortCodeHtml :id="id" :class="previewClass" :html="previewHtml" />
</template>

<script>
import ShortCodeHtml from '../ShortCodeHtml.vue'
import { renderMarkdownPreview } from './markdownPreview.js'

export default {
	components: { ShortCodeHtml },
	props: {
		html: { type: String, default: '' },
		id: { type: String, default: null },
		class: { type: [String, Array, Object], default: '' },
		previewMermaid: { type: Boolean, default: false },
		source: { type: String, default: '' },
	},
	computed: {
		previewClass() { return this.class },
		previewHtml() {
			return renderMarkdownPreview(this.html, {
				previewMermaid: this.previewMermaid,
				source: this.source,
			})
		},
	},
}
</script>
