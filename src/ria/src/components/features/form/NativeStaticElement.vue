<template>
	<component :is="level" v-if="type === 'form.static.heading'" class="user-form-heading">{{ content }}</component>
	<p v-else-if="type === 'form.static.text'" class="user-form-text">{{ content }}</p>
	<div v-else-if="type === 'form.static.html'" class="user-form-rich-text" v-html="safeHtml"></div>
	<hr v-else-if="type === 'form.static.separator'" :class="separatorClass">
	<div v-else-if="type === 'form.static.video' && videoUrl" class="ratio ratio-16x9 user-form-video">
		<iframe :src="videoUrl" title="Lecteur vidéo" loading="lazy" allowfullscreen
			referrerpolicy="strict-origin-when-cross-origin"
			allow="fullscreen; picture-in-picture; encrypted-media" />
	</div>
	<div v-else-if="type === 'form.static.spacer'" class="user-form-spacer" :style="{ height: `${height}px` }"
		aria-hidden="true"></div>
</template>

<script>
import DOMPurify from 'dompurify'
import { videoEmbedUrl } from '../video/videoSources.js'

export default {
	props: {
		question: { type: Object, required: true },
	},
	computed: {
		type() { return this.question.type },
		content() { return this.question.content ?? '' },
		// Le serveur purifie déjà ; la preview édite un brouillon local, donc on
		// repurifie avant le `v-html`.
		safeHtml() { return DOMPurify.sanitize(this.content) },
		level() {
			const level = this.question.config?.level
			return ['h2', 'h3', 'h4'].includes(level) ? level : 'h2'
		},
		separatorClass() {
			const margin = { small: 'my-2', medium: 'my-4', large: 'my-5' }[this.question.config?.spacing]
			return margin ?? 'my-4'
		},
		videoUrl() {
			return videoEmbedUrl(this.question.config?.url ?? '')
		},
		height() {
			const height = Number(this.question.config?.height)
			return Number.isInteger(height) && height >= 4 && height <= 200 ? height : 16
		},
	},
}
</script>

<style scoped>
.user-form-text { white-space: pre-line; }

.user-form-rich-text > :last-child { margin-bottom: 0; }

.user-form-video iframe { border: 0; }

.user-form-spacer { width: 100%; }
</style>
