<template>
	<FormStructureTree :content="content" :selected="selected" :types="types" :locale="locale"
		@select="$emit('select', $event)"
		@add-page="$emit('add-page')"
		@remove-page="$emit('remove-page', $event)"
		@add-section="$emit('add-section', $event)"
		@remove-section="onRemoveSection"
		@add-element="$emit('add-element', $event)"
		@remove-element="$emit('remove-element', $event)"
		@move-element="$emit('move-element', $event)" />
</template>

<script>
import FormStructureTree from './FormStructureTree.vue'

export default {
	components: { FormStructureTree },
	props: {
		content: { type: Object, required: true },
		selected: { type: Object, default: null },
		types: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
	},
	emits: ['select', 'add-page', 'remove-page', 'add-section', 'remove-section', 'add-element', 'remove-element', 'move-element'],
	methods: {
		// `remove-section` porte deux arguments : la page et l'index.
		onRemoveSection(page, index) {
			this.$emit('remove-section', page, index)
		},
	},
}
</script>
