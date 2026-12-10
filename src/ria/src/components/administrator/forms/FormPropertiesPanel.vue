<template>
	<div>
		<h2 class="h5">Propriétés</h2>
		<FormElementInspector :selection="selected" :type="type" :locales="locales" :locale="locale"
			:space-id="spaceId" :errors="errors" />
	</div>
</template>

<script>
import FormElementInspector from './structure/FormElementInspector.vue'

export default {
	components: { FormElementInspector },
	props: {
		selected: { type: Object, default: null },
		types: { type: Array, default: () => [] },
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
		errors: { type: Array, default: () => [] },
	},
	computed: {
		type() {
			const typeId = this.selected?.node?.type
			return this.types.find(type => type.id === typeId) ?? null
		},
	},
}
</script>
