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

		<rich_text_editor v-else-if="question.type === 'form.question.rich_text'"
			:model-value="modelValue ?? ''" :media-space-id="spaceId" :show-ai-button="false"
			:disabled="disabled" @update:model-value="emit" />

		<color_input v-else-if="question.type === 'form.question.color'" :id="question.id"
			:model-value="modelValue ?? ''" :allow-alpha="allowAlpha" :allow-short-hex="false"
			:readonly="false" :disabled="disabled" :invalid="errors.length > 0"
			@update:model-value="emit" />

		<select v-else-if="question.type === 'form.question.country'" :id="question.id" class="form-select"
			:class="selectClass" :value="countryValue" :disabled="disabled"
			:aria-invalid="errors.length > 0" :aria-describedby="describedBy" @change="emitCountry">
			<option value="">{{ placeholder || '—' }}</option>
			<option v-for="country in countryChoices" :key="country.code" :value="country.code">
				{{ country.label }}
			</option>
		</select>

		<input v-else-if="dateMode === 'date'" :id="question.id" type="date" class="form-control"
			:class="inputClass" :value="modelValue ?? ''" :disabled="disabled"
			:min="dateMin" :max="dateMax"
			:aria-invalid="errors.length > 0" :aria-describedby="describedBy"
			@input="emitNullableText">

		<input v-else-if="dateMode === 'time'" :id="question.id" type="time" class="form-control"
			:class="inputClass" :value="modelValue ?? ''" :disabled="disabled"
			:min="dateMin" :max="dateMax" step="1"
			:aria-invalid="errors.length > 0" :aria-describedby="describedBy"
			@input="emitNullableText">

		<calendar v-else-if="dateMode === 'datetime'" :model-value="modelValue" :disabled="disabled"
			@update:model-value="emit" />

		<div v-else-if="question.type === 'form.question.legal'" class="form-check">
			<input :id="question.id" class="form-check-input" type="checkbox"
				:checked="modelValue === true" :disabled="disabled"
				:aria-invalid="errors.length > 0" :aria-describedby="describedBy"
				@change="emit($event.target.checked)">
			<label class="form-check-label" :for="question.id">{{ legalText || question.label }}</label>
		</div>

		<div v-else-if="question.type === 'form.question.rating'" class="user-form-rating" role="group"
			:aria-label="question.label || 'Notation'">
			<button v-for="star in ratingStars" :key="star" type="button" class="btn btn-link p-0 me-1"
				:class="star <= (Number(modelValue) || 0) ? 'text-warning' : 'text-secondary'"
				:disabled="disabled" :aria-pressed="star === modelValue"
				:aria-label="`${star} sur ${ratingMax}`" @click="emit(star)">
				<i :class="star <= (Number(modelValue) || 0) ? 'fa-solid fa-star' : 'fa-regular fa-star'"
					aria-hidden="true"></i>
			</button>
			<button v-if="!question.required && modelValue !== null" type="button"
				class="btn btn-sm btn-outline-secondary ms-2" :disabled="disabled" @click="emit(null)">
				Effacer
			</button>
		</div>

		<div v-else-if="question.type === 'form.question.slider'" class="user-form-slider">
			<input :id="question.id" type="range" class="form-range" :value="Number(modelValue) || 0"
				:min="sliderMin" :max="sliderMax" :step="sliderStep" :disabled="disabled"
				:aria-invalid="errors.length > 0" :aria-describedby="describedBy"
				@input="emitNumber">
			<output :for="question.id" class="text-body-secondary small">{{ modelValue ?? sliderMin }}</output>
		</div>

		<p v-else-if="question.type !== 'form.question.hidden'" class="text-danger mb-0">
			Ce type de question n’est pas disponible.
		</p>
	</div>
</template>

<script>
import { countryOptions } from './countryCodes.js'

export default {
	emits: ['update:modelValue'],
	props: {
		question: { type: Object, required: true },
		modelValue: { type: [String, Number, Boolean, Array, null], default: null },
		errors: { type: Array, default: () => [] },
		disabled: { type: Boolean, default: false },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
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
		allowAlpha() { return this.question.config?.allowAlpha === true },
		countryValue() {
			return String(this.modelValue ?? '').toUpperCase()
		},
		countryChoices() {
			const options = countryOptions(this.locale)
			const current = this.countryValue

			// Un code ancien absent de la liste reste sélectionnable pour ne pas
			// effacer silencieusement une réponse existante.
			if (current !== '' && !options.some(option => option.code === current)) {
				return [...options, { code: current, label: current }]
			}

			return options
		},
		dateMode() {
			return this.question.type === 'form.question.datetime' ? (this.question.config?.mode ?? 'date') : ''
		},
		dateMin() { return this.question.config?.min ?? undefined },
		dateMax() { return this.question.config?.max ?? undefined },
		legalText() { return this.question.config?.text || '' },
		ratingMax() {
			const max = Number(this.question.config?.max)
			return Number.isInteger(max) && max >= 3 && max <= 10 ? max : 5
		},
		ratingStars() { return Array.from({ length: this.ratingMax }, (_, index) => index + 1) },
		sliderMin() {
			const min = Number(this.question.config?.min)
			return Number.isFinite(min) ? min : 0
		},
		sliderMax() {
			const max = Number(this.question.config?.max)
			return Number.isFinite(max) ? max : 100
		},
		sliderStep() {
			const step = Number(this.question.config?.step)
			return Number.isFinite(step) && step > 0 ? step : 1
		},
	},
	methods: {
		emit(value) { this.$emit('update:modelValue', value) },
		emitText(event) { this.emit(event.target.value) },
		emitNullableText(event) { this.emit(event.target.value === '' ? null : event.target.value) },
		emitNumber(event) {
			const value = event.target.value
			this.emit(value === '' ? null : Number(value))
		},
		emitSelect(event) {
			this.emit(event.target.value === '' ? null : event.target.value)
		},
		emitCountry(event) {
			this.emit(event.target.value === '' ? null : event.target.value.toUpperCase())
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

<style scoped>
.user-form-rating .btn-link {
	text-decoration: none;
	font-size: 1.35rem;
	line-height: 1;
}

.user-form-slider output {
	display: inline-block;
	min-width: 3rem;
}
</style>
