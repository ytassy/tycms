<template>
	<div class="lms-multi-picker">
		<div v-if="selectedOptions.length" class="d-flex flex-wrap gap-1 mb-2">
			<span v-for="option in selectedOptions" :key="String(option.value)" class="badge text-bg-secondary d-inline-flex align-items-center gap-2">
				{{ option.label }}
				<button type="button" class="btn-close btn-close-white" :aria-label="`Retirer ${option.label}`" @click="remove(option.value)" />
			</span>
		</div>
		<dropdown_list v-if="availableOptions.length" :items="availableOptions" field="label"
			:search-on-fields="['label']" variant="outline-secondary" @select="add">
			{{ addLabel }}
		</dropdown_list>
		<span v-if="!availableOptions.length && !selectedOptions.length" class="text-body-secondary small">{{ emptyText }}</span>
	</div>
</template>

<script>
import { DropdownList } from '@tycms/api/v1'

export default {
	components: { dropdown_list: DropdownList },
	props: {
		modelValue: { type: Array, default: () => [] },
		options: { type: Array, default: () => [] },
		addLabel: { type: String, default: 'Ajouter une option' },
		emptyText: { type: String, default: 'Aucune option disponible.' },
	},
	emits: ['update:modelValue'],
	computed: {
		selectedOptions() {
			return this.options.filter(option => (this.modelValue ?? []).map(String).includes(String(option.value)))
		},
		availableOptions() {
			return this.options.filter(option => !(this.modelValue ?? []).map(String).includes(String(option.value)))
		},
	},
	methods: {
		add(option) {
			this.$emit('update:modelValue', [...(this.modelValue ?? []), option.value])
		},
		remove(value) {
			this.$emit('update:modelValue', (this.modelValue ?? []).filter(item => String(item) !== String(value)))
		},
	},
}
</script>
