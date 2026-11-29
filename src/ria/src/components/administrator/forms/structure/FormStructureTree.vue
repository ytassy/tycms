<template>
	<div>
		<div class="d-flex align-items-center justify-content-between mb-2">
			<h2 class="h5 mb-0">Structure</h2>
			<button type="button" class="btn btn-sm btn-outline-primary" @click="$emit('add-page')">+ Page</button>
		</div>

		<div v-for="(page, pageIndex) in content.pages" :key="page.id" class="pt-3">
			<div class="d-flex align-items-center gap-1">
				<button type="button" class="btn btn-sm btn-link p-0 text-start flex-grow-1"
					@click="$emit('select', { type: 'page', node: page, pageIndex })">
					Page {{ pageIndex + 1 }} — {{ text(page.title) || '(sans titre)' }}
				</button>
				<button type="button" class="btn btn-sm btn-outline-secondary" @click="$emit('add-section', page)">+ Section</button>
				<button type="button" class="btn btn-sm btn-outline-danger" :disabled="content.pages.length < 2"
					@click="$emit('remove-page', pageIndex)">×</button>
			</div>

			<div v-for="(section, sectionIndex) in page.sections" :key="section.id"
				class="ms-3 mt-2 ps-2 border-start">
				<div class="d-flex align-items-center gap-1">
					<button type="button" class="btn btn-sm btn-link p-0 text-start flex-grow-1"
						@click="$emit('select', { type: 'section', node: section, pageIndex, sectionIndex })">
						Section {{ sectionIndex + 1 }} — {{ text(section.title) || '(sans titre)' }}
					</button>
					<button type="button" class="btn btn-sm btn-outline-danger" :disabled="page.sections.length < 2"
						@click="$emit('remove-section', page, sectionIndex)">×</button>
				</div>

				<ul class="list-unstyled mb-1">
					<li v-for="(element, elementIndex) in section.elements" :key="element.id"
						class="d-flex align-items-center gap-1">
						<button type="button" class="btn btn-sm btn-link p-0 text-start flex-grow-1"
							:class="{ 'fw-bold': selected?.node?.id === element.id }"
							@click="$emit('select', { type: 'element', node: element, pageIndex, sectionIndex, elementIndex })">
							{{ typeLabel(element.type) }}
						</button>
						<button type="button" class="btn btn-sm btn-outline-secondary" :disabled="elementIndex === 0"
							@click="$emit('move-element', { section, index: elementIndex, delta: -1 })">↑</button>
						<button type="button" class="btn btn-sm btn-outline-secondary"
							:disabled="elementIndex === section.elements.length - 1"
							@click="$emit('move-element', { section, index: elementIndex, delta: 1 })">↓</button>
						<button type="button" class="btn btn-sm btn-outline-danger"
							:disabled="element.type === 'form.technical.submit'"
							@click="$emit('remove-element', { section, index: elementIndex })">×</button>
					</li>
				</ul>

				<div class="d-flex gap-1">
					<select v-model="newTypes[section.id]" class="form-select form-select-sm">
						<option value="">Ajouter un élément…</option>
						<option v-for="type in types" :key="type.id" :value="type.id">{{ type.label }}</option>
					</select>
					<button type="button" class="btn btn-sm btn-outline-primary" :disabled="!newTypes[section.id]"
						@click="addElement(section)">+</button>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import { selectLocalizedText } from '../../../common/localizedText.js'

export default {
	props: {
		content: { type: Object, required: true },
		selected: { type: Object, default: null },
		types: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
	},
	emits: ['select', 'add-page', 'remove-page', 'add-section', 'remove-section', 'add-element', 'remove-element', 'move-element'],
	data() {
		return { newTypes: {} }
	},
	methods: {
		text(value) { return selectLocalizedText(value, this.locale) },
		typeLabel(typeId) {
			return this.types.find(type => type.id === typeId)?.label ?? typeId
		},
		addElement(section) {
			const typeId = this.newTypes[section.id]
			if (!typeId) return
			this.$emit('add-element', { section, typeId })
			delete this.newTypes[section.id]
		},
	},
}
</script>
