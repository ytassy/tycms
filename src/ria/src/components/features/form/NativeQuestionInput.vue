<template>
	<div class="user-form-input">
		<input v-if="isText" :id="question.id" :type="inputType" class="form-control" :class="inputClass"
			:value="modelValue ?? ''" :disabled="disabled" :maxlength="maxLength" :placeholder="placeholder"
			:aria-invalid="errors.length > 0" :aria-describedby="describedBy" @input="emitText">

		<textarea v-else-if="question.type === 'form.question.textarea'" :id="question.id" class="form-control"
			:class="inputClass" :rows="rows" :value="modelValue ?? ''" :disabled="disabled"
			:maxlength="maxLength" :placeholder="placeholder"
			:aria-invalid="errors.length > 0" :aria-describedby="describedBy" @input="emitText" />

		<input v-else-if="question.type === 'form.question.number'" :id="question.id" type="number"
			class="form-control" :class="inputClass" :value="modelValue ?? ''" :disabled="disabled"
			:step="step" :placeholder="placeholder"
			:aria-invalid="errors.length > 0" :aria-describedby="describedBy" @input="emitNumber">

		<select v-else-if="question.type === 'form.question.select'" :id="question.id" class="form-select"
			:class="selectClass" :value="modelValue ?? ''" :disabled="disabled" :aria-invalid="errors.length > 0"
			:aria-describedby="describedBy" @change="emitSelect">
			<option value="">{{ placeholder || '—' }}</option>
			<option v-for="option in options" :key="option.value" :value="option.value" :disabled="option.disabled">
				{{ option.label }}
			</option>
		</select>

		<div v-else-if="question.type === 'form.question.radio'" role="radiogroup" :class="layoutContainerClass"
			:aria-invalid="errors.length > 0" :aria-describedby="describedBy">
			<div v-for="option in options" :key="option.value" :class="optionClass">
				<input :id="`${question.id}-${option.value}`" class="form-check-input" type="radio"
					:name="question.id" :value="option.value" :checked="modelValue === option.value"
					:disabled="disabled || option.disabled" @change="emit(option.value)">
				<label class="form-check-label" :for="`${question.id}-${option.value}`">{{ option.label }}</label>
			</div>
		</div>

		<div v-else-if="question.type === 'form.question.checkbox'" :class="layoutContainerClass"
			:aria-invalid="errors.length > 0" :aria-describedby="describedBy">
			<div v-for="option in options" :key="option.value" :class="optionClass">
				<input :id="`${question.id}-${option.value}`" class="form-check-input" type="checkbox"
					:value="option.value" :checked="isChecked(option.value)"
					:disabled="disabled || option.disabled" @change="toggle(option.value)">
				<label class="form-check-label" :for="`${question.id}-${option.value}`">{{ option.label }}</label>
			</div>
		</div>

		<p v-else class="text-danger mb-0">Ce type de question n’est pas disponible.</p>
	</div>
</template>

<script>
export default {
	props: {
		question: { type: Object, required: true },
		modelValue: { type: [String, Number, Boolean, Array, null], default: null },
		errors: { type: Array, default: () => [] },
		disabled: { type: Boolean, default: false },
	},
	computed: {
		isText() {
			return ['form.question.text', 'form.question.email', 'form.question.telephone', 'form.question.url']
				.includes(this.question.type)
		},
		inputType() {
			return {
				'form.question.email': 'email',
				'form.question.telephone': 'tel',
				'form.question.url': 'url',
			}[this.question.type] ?? 'text'
		},
		maxLength() {
			return Number(this.question.config?.max_length) || null
		},
		ui() { return this.question.ui ?? {} },
		placeholder() { return this.ui.placeholder || '' },
		rows() { return Math.min(20, Math.max(2, Number(this.ui.rows) || 4)) },
		inputClass() {
			return {
				'form-control-sm': this.ui.size === 'sm',
				'form-control-lg': this.ui.size === 'lg',
			}
		},
		selectClass() {
			return {
				'form-select-sm': this.ui.size === 'sm',
				'form-select-lg': this.ui.size === 'lg',
			}
		},
		layoutContainerClass() {
			return this.ui.layout === 'inline' ? '' : 'row'
		},
		optionClass() {
			if (this.ui.layout === 'inline') return 'form-check form-check-inline'
			if (this.ui.layout === 'columns_2') return 'form-check col-12 col-sm-6'
			if (this.ui.layout === 'columns_3') return 'form-check col-12 col-sm-4'
			return 'form-check col-12'
		},
		step() {
			const step = this.question.config?.step
			return step !== null && step !== undefined ? step : (this.question.config?.integer ? 1 : 'any')
		},
		describedBy() {
			return this.errors.length ? `${this.question.id}-errors` : undefined
		},
		options() {
			const source = this.question.config?.options_source

			if (source?.mode === 'static') {
				return Array.isArray(source.options) ? source.options : []
			}

			// Les options dynamiques sont déjà préparées et localisées par le serveur.
			return Array.isArray(this.question.config?.options) ? this.question.config.options : []
		},
	},
	methods: {
		emit(value) { this.$emit('update:modelValue', value) },
		emitText(event) { this.emit(event.target.value) },
		emitNumber(event) {
			const value = event.target.value
			this.emit(value === '' ? null : Number(value))
		},
		emitSelect(event) {
			this.emit(event.target.value === '' ? null : event.target.value)
		},
		isChecked(value) {
			return Array.isArray(this.modelValue) && this.modelValue.includes(value)
		},
		toggle(value) {
			const current = Array.isArray(this.modelValue) ? [...this.modelValue] : []
			const index = current.indexOf(value)

			if (index >= 0) current.splice(index, 1)
			else current.push(value)

			this.emit(current)
		},
	},
}
</script>
