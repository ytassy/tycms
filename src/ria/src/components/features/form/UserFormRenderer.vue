<template>
	<div class="user-form-renderer" :class="{ 'user-form-renderer--preview': preview }">
		<div v-if="!currentPage" class="alert alert-warning" role="status">
			Ce formulaire n’a pas de page à afficher.
		</div>

		<form v-else novalidate @submit.prevent="handleSubmit">
			<fieldset :disabled="readonly || busy" class="border-0 p-0 m-0">
				<div class="user-form-page"
					:class="{ 'user-form-target-selected': previewSelectedId === currentPage.id }"
					@click="selectTarget(currentPage.id)">
				<div v-for="section in currentPage.sections" :key="section.id" class="user-form-section"
					:class="{ 'user-form-target-selected': previewSelectedId === section.id }"
					@click.stop="selectTarget(section.id)">
					<h2 v-if="section.show_title && section.title" class="h5">{{ section.title }}</h2>

					<div class="row">
						<div v-for="element in section.elements" :key="element.id" class="mb-3 user-form-element"
							:class="[elementColumnClass(element), element.ui?.css_class, { 'user-form-target-selected': previewSelectedId === element.id }]"
							@click.stop="selectTarget(element.id)">
							<NativeStaticElement v-if="element.kind === 'static'" :question="element" />

							<template v-else-if="element.kind === 'question' && element.type !== 'form.question.hidden'">
								<label v-if="element.type !== 'form.question.legal'" :for="element.id" class="form-label">
									{{ element.label }}
									<span v-if="element.required" class="user-form-required" aria-hidden="true">*</span>
								</label>

								<component :is="questionComponent(element.type)" :question="element"
									:model-value="modelValue[element.id] ?? null" :errors="errorsFor(element.id)"
									:disabled="readonly || busy" :locale="locale" :space-id="spaceId"
									@update:model-value="value => update(element.id, value)" />

								<p v-if="element.help" class="form-text mt-1">{{ element.help }}</p>

								<div v-if="errorsFor(element.id).length" :id="`${element.id}-errors`"
									class="text-danger small mt-1" role="alert">
									<div v-for="code in errorsFor(element.id)" :key="code">{{ message(code) }}</div>
								</div>
							</template>

							<PowCaptcha v-else-if="element.type === 'form.technical.captcha'"
								:model-value="captchaProof" :purpose="captcha?.purpose" :context="captcha?.context"
								:preview="preview" :disabled="readonly || busy" :reset-key="captchaResetKey"
								@update:model-value="$emit('update:captcha', $event)" />
						</div>
					</div>
				</div>
				</div>
			</fieldset>

			<div v-if="!readonly && (pageIndex > 0 || !isLastPage || hasSubmit)"
				class="d-flex flex-wrap gap-2 align-items-center mt-3">
				<button v-if="pageIndex > 0" type="button" class="btn btn-outline-secondary" :disabled="busy"
					@click="previous">{{ previousLabel }}</button>
				<button v-if="!isLastPage" type="button" class="btn btn-primary" :disabled="busy"
					@click="next">{{ nextLabel }}</button>
				<button v-else-if="hasSubmit" :type="preview ? 'button' : 'submit'"
					class="btn user-form-submit" :class="[submitVariantClass, { 'user-form-submit-preview': preview }]"
					:disabled="!preview && busy"
					:aria-disabled="preview ? 'true' : null"
					:title="preview ? 'Aperçu : la soumission est désactivée' : null">
					<span v-if="busy" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
					{{ submitLabel }}
				</button>
			</div>

		</form>
	</div>
</template>

<script>
import NativeQuestionInput from './NativeQuestionInput.vue'
import NativeStaticElement from './NativeStaticElement.vue'
import PowCaptcha from './PowCaptcha.vue'
import { userFormErrorMessage } from './errorMessages.js'
import { resolveUserFormQuestionComponent } from '../../../application/userFormRegistry.js'

export default {
	components: { NativeQuestionInput, NativeStaticElement, PowCaptcha },
	emits: ['select', 'update:captcha'],
	props: {
		content: { type: Object, required: true },
		modelValue: { type: Object, default: () => ({}) },
		errors: { type: Object, default: () => ({}) },
		captcha: { type: Object, default: null },
		captchaProof: { type: Object, default: null },
		captchaResetKey: { type: Number, default: 0 },
		mode: { type: String, default: 'create' },
		busy: { type: Boolean, default: false },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
		previousLabel: { type: String, default: 'Précédent' },
		nextLabel: { type: String, default: 'Suivant' },
		previewSelectedId: { type: String, default: null },
	},
	data() {
		return { pageIndex: 0, localErrors: {} }
	},
	computed: {
		pages() { return this.content?.pages ?? [] },
		currentPage() { return this.pages[this.pageIndex] ?? this.pages[0] ?? null },
		isLastPage() { return this.pageIndex >= this.pages.length - 1 },
		hasSubmit() {
			return this.pages.some(page => (page.sections ?? []).some(section =>
				(section.elements ?? []).some(element => element.type === 'form.technical.submit')))
		},
		readonly() { return this.mode === 'readonly' },
		preview() { return this.mode === 'preview' },
		submitLabel() {
			const last = this.pages[this.pages.length - 1]
			const button = last?.sections
				?.flatMap(section => section.elements ?? [])
				.find(element => element.type === 'form.technical.submit')

			return button?.config?.label || 'Envoyer'
		},
		submitVariantClass() {
			const last = this.pages[this.pages.length - 1]
			const button = last?.sections
				?.flatMap(section => section.elements ?? [])
				.find(element => element.type === 'form.technical.submit')

			return button?.config?.variant === 'secondary' ? 'btn-outline-secondary' : 'btn-primary'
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
					if (element.type === 'form.question.hidden') continue
					const value = this.modelValue[element.id]
					const acceptedLegal = element.type !== 'form.question.legal' || value === true
					if (this.isEmpty(value) || !acceptedLegal) errors[element.id] = ['required']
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
		elementColumnClass(element) {
			const cols = Math.min(12, Math.max(1, Number(element.ui?.cols) || 12))
			return ['col-12', `col-md-${cols}`]
		},
		selectTarget(nodeId) {
			if (this.preview) this.$emit('select', nodeId)
		},
		handleSubmit() { if (!this.preview) this.submit() },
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

<style scoped>
.user-form-target-selected {
	outline: 2px dashed var(--bs-border-color, #ced4da);
	outline-offset: 3px;
	border-radius: .375rem;
}

.user-form-renderer--preview .user-form-page,
.user-form-renderer--preview .user-form-section,
.user-form-renderer--preview .user-form-element {
	cursor: pointer;
}

.user-form-submit-preview { cursor: not-allowed; }

/* L'espace sépare deux sections, sans alourdir l'espace avant les boutons. */
.user-form-section + .user-form-section {
	margin-top: 2rem;
}

.user-form-required {
	margin-left: .1rem;
	color: var(--bs-danger, #dc3545);
	opacity: .65;
}
</style>
