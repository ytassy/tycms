<template>
	<div class="form-condition-value">
		<template v-if="mode === 'list'">
			<div v-if="options.length" class="d-flex flex-wrap gap-2">
				<div v-for="option in options" :key="option.value" class="form-check">
					<input :id="`${inputKey}-${option.value}`" class="form-check-input" type="checkbox"
						:checked="isChecked(option.value)" :disabled="option.disabled"
						@change="toggle(option.value)">
					<label class="form-check-label small" :for="`${inputKey}-${option.value}`">{{ option.label }}</label>
				</div>
			</div>
			<input v-else :value="listText" class="form-control form-control-sm" :placeholder="listPlaceholder"
				@input="emitList">
		</template>

		<template v-else-if="valueMode === 'number'">
			<input :value="modelValue ?? ''" type="number" step="any" class="form-control form-control-sm"
				@input="emitNumber">
		</template>

		<div v-else-if="valueMode === 'boolean'" class="form-check">
			<input :id="`${inputKey}-boolean`" class="form-check-input" type="checkbox"
				:checked="modelValue === true" @change="emit($event.target.checked)">
			<label class="form-check-label small" :for="`${inputKey}-boolean`">
				{{ modelValue === true ? 'Vrai' : 'Faux' }}
			</label>
		</div>

		<select v-else-if="valueMode === 'options' && options.length" :value="modelValue ?? ''"
			class="form-select form-select-sm" @change="emitSelect">
			<option value="">—</option>
			<option v-for="option in options" :key="option.value" :value="option.value" :disabled="option.disabled">
				{{ option.label }}
			</option>
		</select>

		<input v-else :value="modelValue ?? ''" class="form-control form-control-sm" :placeholder="textPlaceholder"
			@input="emit($event.target.value)">
	</div>
</template>

<script>
import { parseList, parseScalar, staticOptions, valueModeForQuestion } from './conditionModel.js'

export default {
	props: {
		question: { type: Object, default: null },
		modelValue: { type: [String, Number, Boolean, Array, null], default: null },
		mode: { type: String, default: 'single' },
		locale: { type: String, default: 'fr' },
	},
	emits: ['update:modelValue'],
	data() {
		return { inputKey: crypto.randomUUID() }
	},
	computed: {
		valueMode() { return valueModeForQuestion(this.question) },
		options() { return staticOptions(this.question, this.locale) },
		listText() {
			return Array.isArray(this.modelValue) ? this.modelValue.join(', ') : ''
		},
		listPlaceholder() {
			return this.valueMode === 'number' ? '1, 2, 3' : 'valeur 1, valeur 2'
		},
		textPlaceholder() {
			if (this.question?.type !== 'form.question.datetime') return ''
			return {
				date: 'AAAA-MM-JJ',
				time: 'HH:MM:SS',
				datetime: 'AAAA-MM-JJTHH:MM:SSZ',
			}[this.question?.config?.mode] ?? 'AAAA-MM-JJ'
		},
	},
	methods: {
		emit(value) { this.$emit('update:modelValue', value) },
		emitNumber(event) {
			const value = event.target.value === '' ? null : Number(event.target.value)
			this.emit(Number.isFinite(value) ? value : null)
		},
		emitSelect(event) { this.emit(event.target.value === '' ? null : event.target.value) },
		emitList(event) { this.emit(parseList(event.target.value, this.question)) },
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
