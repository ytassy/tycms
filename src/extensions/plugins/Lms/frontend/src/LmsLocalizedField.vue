<template>
	<div class="lms-localized-field mb-3">
		<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
			<label class="form-label mb-0">
				{{ label }}<span v-if="required" class="text-danger ms-1" aria-hidden="true">*</span>
			</label>
			<div v-if="availableLocales.length > 1" class="btn-group btn-group-sm" role="group" :aria-label="`Langue de ${label}`">
				<button v-for="locale in availableLocales" :key="locale" type="button" class="btn"
					:class="selectedLocale === locale ? 'btn-primary' : 'btn-outline-secondary'"
					:aria-pressed="selectedLocale === locale" @click="selectedLocale = locale">{{ locale.toUpperCase() }}</button>
			</div>
		</div>

		<rich_text_editor v-if="mode === 'rich'" :key="`${selectedLocale}:${editorKey}`"
			:model-value="textFor(selectedLocale)" :media-space-id="spaceId" expandable
			@update:model-value="updateText(selectedLocale, $event)" />
		<markdown_editor v-else-if="mode === 'markdown'" :key="`${selectedLocale}:${editorKey}`"
			:model-value="textFor(selectedLocale)" :media-space-id="spaceId" :preview-mermaid="previewMermaid"
			@update:model-value="updateText(selectedLocale, $event)" />
		<textarea v-else-if="mode === 'textarea'" class="form-control" rows="4" :maxlength="maxLength"
			:value="textFor(selectedLocale)" :aria-label="label" @input="updateText(selectedLocale, $event.target.value)" />
		<input v-else class="form-control" type="text" :maxlength="maxLength" :value="textFor(selectedLocale)"
			:aria-label="label" @input="updateText(selectedLocale, $event.target.value)">
	</div>
</template>

<script>
import { RichTextEditor } from '@tycms/api/v1'
import { MarkdownEditor } from '@tycms/api/v1'

export default {
	components: { rich_text_editor: RichTextEditor, markdown_editor: MarkdownEditor },
	props: {
		modelValue: { type: [String, Object], default: '' },
		label: { type: String, required: true },
		locales: { type: Array, default: () => [] },
		mode: { type: String, default: 'text' },
		required: { type: Boolean, default: false },
		maxLength: { type: Number, default: 500 },
		spaceId: { type: Number, default: 0 },
		previewMermaid: { type: Boolean, default: false },
	},
	emits: ['update:modelValue'],
	data() {
		return { selectedLocale: this.locales[0] ?? 'fr', editorKey: 0 }
	},
	computed: {
		availableLocales() {
			return this.locales.length ? this.locales : ['fr']
		},
	},
	watch: {
		locales: {
			handler() { if (!this.availableLocales.includes(this.selectedLocale)) this.selectedLocale = this.availableLocales[0] },
		},
	},
	methods: {
		textFor(locale) {
			if (this.modelValue !== null && typeof this.modelValue === 'object' && !Array.isArray(this.modelValue)) {
				return this.modelValue[locale] ?? ''
			}
			return typeof this.modelValue === 'string' ? this.modelValue : ''
		},
		updateText(locale, value) {
			const current = this.modelValue !== null && typeof this.modelValue === 'object' && !Array.isArray(this.modelValue)
				? { ...this.modelValue }
				: {}
			current[locale] = value
			this.$emit('update:modelValue', current)
		},
	},
}
</script>
