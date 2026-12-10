<template>
	<div>
		<div class="d-flex align-items-center justify-content-between mb-2">
			<h2 class="h5 mb-0">Structure</h2>
			<button type="button" class="btn btn-sm btn-outline-primary" @click="$emit('add-page')">+ Page</button>
		</div>

		<div v-for="(page, pageIndex) in content.pages" :key="page.id" class="border rounded p-2 mb-2">
			<div class="form-tree-row" :class="{ 'form-tree-row--active': selected?.node?.id === page.id }"
				@click="selectRow({ type: 'page', node: page, pageIndex })">
				<button type="button" class="form-tree-row-label">
					Page {{ pageIndex + 1 }} — {{ text(page.title) || '(sans titre)' }}
				</button>
				<button type="button" class="btn btn-sm btn-outline-secondary"
					@click.stop="$emit('add-section', page)">+ Section</button>
				<button type="button" class="btn btn-sm btn-outline-danger" :disabled="content.pages.length < 2"
					@click.stop="$emit('remove-page', pageIndex)">×</button>
			</div>

			<div v-for="(section, sectionIndex) in page.sections" :key="section.id"
				class="ms-3 mt-2 ps-2 border-start">
				<div class="form-tree-row" :class="{ 'form-tree-row--active': selected?.node?.id === section.id }"
					@click="selectRow({ type: 'section', node: section, pageIndex, sectionIndex })">
					<button type="button" class="form-tree-row-label">
						Section {{ sectionIndex + 1 }} — {{ text(section.title) || '(sans titre)' }}
					</button>
					<button type="button" class="btn btn-sm btn-outline-danger" :disabled="page.sections.length < 2"
						@click.stop="$emit('remove-section', page, sectionIndex)">×</button>
				</div>

				<ul class="list-unstyled mb-1">
					<li v-for="(element, elementIndex) in section.elements" :key="element.id" class="form-tree-row"
						:class="{ 'form-tree-row--active': selected?.node?.id === element.id }"
						@click="selectRow({ type: 'element', node: element, pageIndex, sectionIndex, elementIndex })">
						<button type="button" class="form-tree-row-label">{{ typeLabel(element.type) }}</button>
						<button type="button" class="btn btn-sm btn-outline-secondary"
							:disabled="canMoveElementInContent(section, elementIndex, -1)"
							@click.stop="$emit('move-element', { section, index: elementIndex, delta: -1 })">↑</button>
						<button type="button" class="btn btn-sm btn-outline-secondary"
							:disabled="canMoveElementInContent(section, elementIndex, 1)"
							@click.stop="$emit('move-element', { section, index: elementIndex, delta: 1 })">↓</button>
						<button type="button" class="btn btn-sm btn-outline-danger"
							@click.stop="$emit('remove-element', { section, index: elementIndex })">×</button>
					</li>
				</ul>

				<button type="button" class="btn btn-sm btn-outline-secondary w-100 mt-1 form-add-element-trigger"
					:id="triggerId(section)" :aria-expanded="isAdding(section)"
					:aria-controls="isAdding(section) ? addPanelId(section) : undefined"
					@click="toggleAdd(section)">
					<i class="fa-solid fa-plus me-1" aria-hidden="true"></i> Ajouter un élément
				</button>

				<div v-if="isAdding(section)" :id="addPanelId(section)" ref="addPanel"
					class="form-add-element-panel border rounded p-2 mt-2" role="group"
					aria-label="Types d'éléments disponibles" tabindex="-1" @keydown.esc="closeAdd(true)">
					<div v-for="group in typeGroups" :key="group.label" class="mb-2">
						<div class="text-uppercase small text-body-secondary fw-semibold mb-1 form-type-group-title">
							<i :class="groupIcon(group)" class="me-1" aria-hidden="true"></i>{{ group.label }}
						</div>
						<div class="d-flex flex-wrap gap-1">
							<button v-for="type in group.types" :key="type.id" type="button"
								class="btn btn-sm btn-outline-secondary form-add-element-type"
								@click="chooseType(type)">
								<i :class="typeIcon(type)" class="me-1" aria-hidden="true"></i>{{ type.label }}
							</button>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import { selectLocalizedText } from '../../../common/localizedText.js'
import { canMoveElement } from '../formStructure.js'

export default {
	props: {
		content: { type: Object, required: true },
		selected: { type: Object, default: null },
		types: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
	},
	emits: ['select', 'add-page', 'remove-page', 'add-section', 'remove-section', 'add-element', 'remove-element', 'move-element'],
	data() {
		return { adding: { open: false, sectionId: null } }
	},
	computed: {
		typeGroups() {
			const groups = new Map()

			for (const type of this.types) {
				const category = type.category || 'Autres'
				if (!groups.has(category)) groups.set(category, [])
				groups.get(category).push(type)
			}

			return [...groups.entries()].map(([label, types]) => ({ label, types }))
		},
	},
	methods: {
		text(value) { return selectLocalizedText(value, this.locale) },
		typeLabel(typeId) {
			return this.types.find(type => type.id === typeId)?.label ?? typeId
		},
		typeIcon(type) { return type.icon || 'fa-solid fa-plus' },
		groupIcon(group) { return group.types[0]?.category_icon || 'fa-solid fa-plus' },
		selectRow(target) { this.$emit('select', target) },
		canMoveElementInContent(section, index, delta) {
			return canMoveElement(this.content, section, index, delta)
		},
		sectionKey(section) { return section.id },
		isAdding(section) { return this.adding.open && this.adding.sectionId === this.sectionKey(section) },
		addPanelId(section) { return `form-add-panel-${this.sectionKey(section)}` },
		triggerId(section) { return `form-add-trigger-${this.sectionKey(section)}` },
		toggleAdd(section) {
			if (this.isAdding(section)) {
				this.closeAdd()
				return
			}

			this.adding = { open: true, sectionId: this.sectionKey(section) }
			this.$nextTick(() => {
				const panel = this.$refs.addPanel
				const target = Array.isArray(panel) ? panel[0] : panel
				target?.focus?.()
			})
		},
		closeAdd(returnFocus = false) {
			const sectionId = this.adding.sectionId
			this.adding = { open: false, sectionId: null }
			if (returnFocus && sectionId !== null) {
				this.$nextTick(() => document.getElementById(`form-add-trigger-${sectionId}`)?.focus())
			}
		},
		chooseType(type) {
			if (!this.adding.open) return
			const section = this.content.pages
				.flatMap(page => page.sections ?? [])
				.find(candidate => this.sectionKey(candidate) === this.adding.sectionId)
			if (!section) {
				this.closeAdd()
				return
			}
			this.$emit('add-element', { section, typeId: type.id })
			this.closeAdd()
		},
	},
}
</script>

<style scoped>
.form-add-element-trigger { border-style: dashed; }

.form-add-element-panel {
	background: var(--bs-body-bg, #fff);
}

.form-add-element-type {
	display: inline-flex;
	align-items: center;
}

.form-type-group-title {
	padding: .2rem .4rem;
	background:  #eeeff1;
	border-radius: .25rem;
}

.form-tree-row {
	display: flex;
	align-items: center;
	gap: .25rem;
	padding: .25rem .4rem;
	margin: 0 -.4rem;
	border-radius: .375rem;
	cursor: pointer;
}

.form-tree-row:hover {
	background: var(--bs-tertiary-bg, #f1f3f5);
}

.form-tree-row--active {
	background: var(--bs-secondary-bg, #e9ecef);
}

.form-tree-row--active .form-tree-row-label {
	font-weight: 600;
}

.form-tree-row-label {
	flex: 1 1 auto;
	min-width: 0;
	padding: 0;
	border: 0;
	background: transparent;
	color: inherit;
	text-align: left;
	font-size: inherit;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
</style>
