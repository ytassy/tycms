<template>
	<div class="user-form-renderer">
		<div v-if="!currentPage" class="alert alert-warning" role="status">
			Ce formulaire n’a pas de page à afficher.
		</div>

		<form v-else novalidate @submit.prevent="submit">
			<fieldset :disabled="readonly || preview || busy" class="border-0 p-0 m-0">
				<div v-for="section in currentPage.sections" :key="section.id" class="user-form-section mb-4">
					<h2 v-if="section.show_title && section.title" class="h5">{{ section.title }}</h2>

					<div v-for="element in section.elements" :key="element.id" class="mb-3">
						<NativeStaticElement v-if="element.kind === 'static'" :question="element" />

						<template v-else-if="element.kind === 'question'">
							<label :for="element.id" class="form-label">
								{{ element.label }}
								<span v-if="element.required" class="text-danger" aria-hidden="true">*</span>
							</label>
							<p v-if="element.help" class="form-text mt-0">{{ element.help }}</p>

							<component :is="questionComponent(element.type)" :question="element"
								:model-value="modelValue[element.id] ?? null" :errors="errorsFor(element.id)"
								:disabled="readonly || preview || busy"
								@update:model-value="value => update(element.id, value)" />

							<div v-if="errorsFor(element.id).length" :id="`${element.id}-errors`"
								class="text-danger small mt-1" role="alert">
								<div v-for="code in errorsFor(element.id)" :key="code">{{ message(code) }}</div>
							</div>
						</template>
					</div>
				</div>
			</fieldset>

			<div v-if="!readonly" class="d-flex flex-wrap gap-2 align-items-center mt-3">
				<button v-if="pageIndex > 0" type="button" class="btn btn-outline-secondary" :disabled="busy"
					@click="previous">{{ previousLabel }}</button>
				<button v-if="!isLastPage" type="button" class="btn btn-primary" :disabled="busy"
					@click="next">{{ nextLabel }}</button>
				<button v-else type="submit" class="btn btn-primary" :disabled="busy || preview">
					<span v-if="busy" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
					{{ submitLabel }}
				</button>
			</div>

			<p v-if="preview" class="form-text mt-2">Aperçu : aucune réponse n’est enregistrée.</p>
		</form>
	</div>
</template>

<script>
import NativeQuestionInput from './NativeQuestionInput.vue'
import NativeStaticElement from './NativeStaticElement.vue'
import { userFormErrorMessage } from './errorMessages.js'
import { resolveUserFormQuestionComponent } from '../../../application/userFormRegistry.js'

export default {
	components: { NativeQuestionInput, NativeStaticElement },
	props: {
		content: { type: Object, required: true },
		modelValue: { type: Object, default: () => ({}) },
		errors: { type: Object, default: () => ({}) },
		mode: { type: String, default: 'create' },
		busy: { type: Boolean, default: false },
		previousLabel: { type: String, default: 'Précédent' },
		nextLabel: { type: String, default: 'Suivant' },
	},
	data() {
		return { pageIndex: 0, localErrors: {} }
	},
	computed: {
		pages() { return this.content?.pages ?? [] },
		currentPage() { return this.pages[this.pageIndex] ?? this.pages[0] ?? null },
		isLastPage() { return this.pageIndex >= this.pages.length - 1 },
		readonly() { return this.mode === 'readonly' },
		preview() { return this.mode === 'preview' },
		submitLabel() {
			const last = this.pages[this.pages.length - 1]
			const button = last?.sections
				?.flatMap(section => section.elements ?? [])
				.find(element => element.type === 'form.technical.submit')

			return button?.config?.label || 'Envoyer'
		},
	},
	methods: {
		message(code) { return userFormErrorMessage(code) },
		questionComponent(typeId) {
			return resolveUserFormQuestionComponent(typeId, 'input') ?? NativeQuestionInput
		},
		update(questionId, value) {
			this.$emit('update:modelValue', { ...this.modelValue, [questionId]: value })
			if (this.localErrors[questionId]) {
				const next = { ...this.localErrors }
				delete next[questionId]
				this.localErrors = next
			}
		},
		errorsFor(questionId) {
			return [...(this.errors?.[questionId] ?? []), ...(this.localErrors?.[questionId] ?? [])]
		},
		isEmpty(value) {
			return value === null || value === undefined
				|| (typeof value === 'string' && value.trim() === '')
				|| (Array.isArray(value) && value.length === 0)
		},
		validatePage(page) {
			const errors = {}

			for (const section of page?.sections ?? []) {
				for (const element of section.elements ?? []) {
					if (element.kind !== 'question' || !element.required) continue
					if (this.isEmpty(this.modelValue[element.id])) errors[element.id] = ['required']
				}
			}

			return errors
		},
		validateAll() {
			return this.pages.reduce((errors, page) => ({ ...errors, ...this.validatePage(page) }), {})
		},
		next() {
			this.localErrors = this.validatePage(this.currentPage)
			if (Object.keys(this.localErrors).length) return
			this.pageIndex += 1
			this.focusPage()
		},
		previous() {
			if (this.pageIndex > 0) this.pageIndex -= 1
			this.focusPage()
		},
		submit() {
			this.localErrors = this.validateAll()
			if (Object.keys(this.localErrors).length) {
				this.pageIndex = this.pages.findIndex(page => Object.keys(this.validatePage(page)).length >= 0
					&& page.sections.some(section => section.elements.some(element =>
						this.localErrors[element.id])))
				if (this.pageIndex < 0) this.pageIndex = 0
				this.focusPage()
				return
			}
			this.$emit('submit')
		},
		focusPage() {
			this.$nextTick(() => {
				this.$el?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
				const heading = this.$el?.querySelector?.('h2')
				if (heading) {
					heading.setAttribute('tabindex', '-1')
					heading.focus({ preventScroll: true })
				}
			})
		},
	},
}
</script>
