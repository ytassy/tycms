<template>
	<div class="border rounded p-2 mb-2">
		<div class="row g-1 align-items-end">
			<div class="col-sm-3">
				<label class="form-label small mb-1">Action</label>
				<select :value="kind" class="form-select form-select-sm" @change="changeKind">
					<option value="show">Afficher</option>
					<option value="hide">Masquer</option>
					<option value="set_value">Définir la valeur</option>
					<option value="copy_value">Copier la valeur</option>
				</select>
			</div>

			<div class="col-sm-4">
				<label class="form-label small mb-1">Cible</label>
				<select :value="action.target ?? ''" class="form-select form-select-sm" @change="changeTarget">
					<option value="">—</option>
					<option v-for="target in targetChoices" :key="target.id" :value="target.id">
						{{ target.label }}
					</option>
				</select>
			</div>

			<div v-if="kind === 'copy_value'" class="col-sm-3">
				<label class="form-label small mb-1">Source</label>
				<select :value="action.source ?? ''" class="form-select form-select-sm" @change="changeSource">
					<option value="">—</option>
					<option v-for="question in copySources" :key="question.id" :value="question.id">
						{{ questionLabel(question, locale) }}
					</option>
				</select>
			</div>

			<div v-if="kind === 'set_value'" class="col-sm-3">
				<label class="form-label small mb-1">Valeur</label>
				<FormConditionValueInput :question="targetQuestion" :mode="targetQuestion?.type === 'form.question.checkbox' ? 'list' : 'single'"
					:model-value="action.value" :locale="locale" @update:model-value="setValue" />
			</div>

			<div class="col-sm-auto">
				<button type="button" class="btn btn-sm btn-outline-danger" title="Supprimer cette action"
					aria-label="Supprimer cette action" @click="$emit('remove')">×</button>
			</div>
		</div>

		<p v-if="kind === 'copy_value'" class="form-text mb-0 mt-1">
			La source doit rester visible et non calculée par une autre règle.
		</p>
	</div>
</template>

<script>
import {
	collectControllableTargets,
	collectQuestions,
	collectReadableQuestions,
	collectTargets,
	defaultValueForQuestion,
	questionLabel,
} from './conditionModel.js'
import FormConditionValueInput from './FormConditionValueInput.vue'

export default {
	name: 'FormConditionActionEditor',
	components: { FormConditionValueInput },
	props: {
		action: { type: Object, required: true },
		content: { type: Object, required: true },
		locale: { type: String, default: 'fr' },
	},
	emits: ['remove'],
	computed: {
		kind() { return this.action.action },
		questions() { return collectQuestions(this.content) },
		setTargets() { return collectControllableTargets(this.content) },
		copySources() { return collectReadableQuestions(this.content) },
		allTargets() { return collectTargets(this.content, this.locale) },
		targetChoices() {
			if (this.kind === 'set_value' || this.kind === 'copy_value') {
				return this.setTargets.map(question => ({
					id: question.id,
					label: questionLabel(question, this.locale),
				}))
			}
			return this.allTargets
		},
		targetQuestion() {
			return this.questions.find(question => question.id === this.action.target) ?? null
		},
	},
	created() {
		if (!this.action.action) this.action.action = 'hide'
		if (!this.action.target) this.action.target = this.targetChoices[0]?.id ?? ''
	},
	methods: {
		questionLabel,
		changeKind(event) {
			this.action.action = event.target.value
			delete this.action.value
			delete this.action.source

			if (this.kind === 'set_value' || this.kind === 'copy_value') {
				if (!this.setTargets.some(question => question.id === this.action.target)) {
					this.action.target = this.setTargets[0]?.id ?? ''
				}
				if (this.kind === 'set_value') this.setDefaultValue()
				return
			}

			if (!this.allTargets.some(target => target.id === this.action.target)) {
				this.action.target = this.allTargets[0]?.id ?? ''
			}
		},
		changeTarget(event) {
			this.action.target = event.target.value
			if (this.kind === 'set_value') this.setDefaultValue()
		},
		changeSource(event) {
			this.action.source = event.target.value
		},
		setValue(value) {
			this.action.value = value
		},
		setDefaultValue() {
			const question = this.targetQuestion
			this.action.value = question ? defaultValueForQuestion(question) : null
		},
	},
}
</script>
