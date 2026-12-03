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
				<div v-for="section in visibleSections(currentPage)" :key="section.id" class="user-form-section"
					:class="{ 'user-form-target-selected': previewSelectedId === section.id }"
					@click.stop="selectTarget(section.id)">
					<h2 v-if="section.show_title && section.title" class="h5">{{ section.title }}</h2>

					<div class="row">
						<div v-for="element in visibleElements(section)" :key="element.id" class="mb-3 user-form-element"
							:class="[elementColumnClass(element), element.ui?.css_class, { 'user-form-target-selected': previewSelectedId === element.id }]"
							@click.stop="selectTarget(element.id)">
							<NativeStaticElement v-if="element.kind === 'static'" :question="element" />

							<template v-else-if="element.kind === 'question' && element.type !== 'form.question.hidden'">
								<label v-if="element.type !== 'form.question.legal'" :for="element.id" class="form-label">
									{{ element.label }}
									<span v-if="element.required" class="user-form-required" aria-hidden="true">*</span>
								</label>

								<component :is="questionComponent(element.type)" :question="element"
									:model-value="valueFor(element.id)" :errors="errorsFor(element.id)"
									:disabled="readonly || busy || isControlled(element.id)" :locale="locale"
									:space-id="spaceId"
									@update:model-value="value => update(element.id, value)" />

								<p v-if="element.help" class="form-text mt-1">{{ element.help }}</p>
								<p v-if="isControlled(element.id)" class="form-text mt-1">
									Valeur calculée automatiquement.
								</p>

								<div v-if="errorsFor(element.id).length" :id="`${element.id}-errors`"
									class="text-danger small mt-1" role="alert">
									<div v-for="code in errorsFor(element.id)" :key="code">{{ message(code) }}</div>
								</div>
							</template>

							<PowCaptcha v-else-if="element.type === 'form.technical.captcha' && showCaptcha"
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
import { evaluateRules } from './formConditions.js'
import { userFormErrorMessage } from './errorMessages.js'
import { resolveUserFormQuestionComponent } from '../../../application/userFormRegistry.js'

export default {
	components: { NativeQuestionInput, NativeStaticElement, PowCaptcha },
	emits: ['select', 'submit', 'update:modelValue', 'update:captcha'],
	props: {
		content: { type: Object, required: true },
		modelValue: { type: Object, default: () => ({}) },
		errors: { type: Object, default: () => ({}) },
		captcha: { type: Object, default: null },
		captchaProof: { type: Object, default: null },
		captchaResetKey: { type: Number, default: 0 },
		conditionsEnabled: { type: Boolean, default: true },
		submitOverrideLabel: { type: String, default: null },
		validateRequired: { type: Boolean, default: true },
		showCaptcha: { type: Boolean, default: true },
		mode: { type: String, default: 'create' },
		busy: { type: Boolean, default: false },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
		previousLabel: { type: String, default: 'Précédent' },
		nextLabel: { type: String, default: 'Suivant' },
		previewSelectedId: { type: String, default: null },
	},
	data() {
		return { pageIndex: 0, currentPageId: null, localErrors: {} }
	},
	computed: {
		pages() { return this.content?.pages ?? [] },
		conditions() {
			if (this.conditionsEnabled) return evaluateRules(this.content, this.modelValue)

			// L'aperçu de l'éditeur montre toute la structure, y compris les
			// éléments qu'une règle masquerait en public.
			return {
				visibility: {},
				controlled: {},
				isVisible: () => true,
				isControlled: () => false,
				controlledValue: () => null,
			}
		},
		visiblePages() { return this.pages.filter(page => this.conditions.isVisible(page.id)) },
		currentPage() { return this.visiblePages[this.pageIndex] ?? this.visiblePages[0] ?? null },
		isLastPage() { return this.pageIndex >= this.visiblePages.length - 1 },
		hasSubmit() {
			if (this.submitOverrideLabel !== null) return true

			return this.visiblePages.some(page => (page.sections ?? []).some(section =>
				this.conditions.isVisible(section.id)
				&& (section.elements ?? []).some(element => this.conditions.isVisible(element.id)
					&& element.type === 'form.technical.submit')))
		},
		readonly() { return this.mode === 'readonly' },
		preview() { return this.mode === 'preview' },
		submitLabel() {
			if (this.submitOverrideLabel !== null) return this.submitOverrideLabel

			const last = this.visiblePages[this.visiblePages.length - 1]
			const button = last?.sections
				?.filter(section => this.conditions.isVisible(section.id))
				.flatMap(section => (section.elements ?? []).filter(element => this.conditions.isVisible(element.id)))
				.find(element => element.type === 'form.technical.submit')

			return button?.config?.label || 'Envoyer'
		},
		submitVariantClass() {
			if (this.submitOverrideLabel !== null) return 'btn-primary'

			const last = this.visiblePages[this.visiblePages.length - 1]
			const button = last?.sections
				?.filter(section => this.conditions.isVisible(section.id))
				.flatMap(section => (section.elements ?? []).filter(element => this.conditions.isVisible(element.id)))
				.find(element => element.type === 'form.technical.submit')

			return button?.config?.variant === 'secondary' ? 'btn-outline-secondary' : 'btn-primary'
		},
	},
	watch: {
		currentPage: {
			immediate: true,
			handler(page) {
				if (page) this.currentPageId = page.id
			},
		},
		visiblePages(pages) {
			if (pages.length === 0) {
				this.pageIndex = 0
				return
			}

			const index = this.currentPageId
				? pages.findIndex(page => page.id === this.currentPageId)
				: -1

			this.pageIndex = index >= 0 ? index : Math.min(this.pageIndex, pages.length - 1)
		},
	},
	methods: {
		message(code) { return userFormErrorMessage(code) },
		visibleSections(page) {
			return (page?.sections ?? []).filter(section => this.conditions.isVisible(section.id))
		},
		visibleElements(section) {
			return (section?.elements ?? []).filter(element => this.conditions.isVisible(element.id))
		},
		isControlled(questionId) {
			return this.conditions.isControlled(questionId)
		},
		valueFor(questionId) {
			return this.isControlled(questionId)
				? this.conditions.controlledValue(questionId)
				: (this.modelValue[questionId] ?? null)
		},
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

			// Un brouillon relu par l'administration peut rester incomplet ; le
			// serveur filtre déjà les erreurs `required` dans ce cas.
			if (!this.validateRequired) return errors

			for (const section of this.visibleSections(page)) {
				for (const element of this.visibleElements(section)) {
					if (element.kind !== 'question' || !element.required) continue
					if (element.type === 'form.question.hidden' || this.isControlled(element.id)) continue
					const value = this.modelValue[element.id]
					const acceptedLegal = element.type !== 'form.question.legal' || value === true
					if (this.isEmpty(value) || !acceptedLegal) errors[element.id] = ['required']
				}
			}

			return errors
		},
		validateAll() {
			return this.visiblePages.reduce((errors, page) => ({ ...errors, ...this.validatePage(page) }), {})
		},
		next() {
			this.localErrors = this.validatePage(this.currentPage)
			if (Object.keys(this.localErrors).length) return
			if (this.pageIndex < this.visiblePages.length - 1) this.pageIndex += 1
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
				const index = this.visiblePages.findIndex(page =>
					Object.keys(this.validatePage(page)).length > 0)
				this.pageIndex = index >= 0 ? index : 0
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
