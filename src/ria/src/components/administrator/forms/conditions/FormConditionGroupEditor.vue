<template>
	<div class="form-condition-group" :class="{ 'form-condition-group--nested': depth > 0 }">
		<template v-if="kind === 'leaf'">
			<div class="row g-1 align-items-end">
				<div class="col-sm-5">
					<label class="form-label small mb-1" :for="`condition-question-${depth}`">Question</label>
					<select :id="`condition-question-${depth}`" :value="condition.question ?? ''"
						class="form-select form-select-sm" @change="changeQuestion">
						<option value="">—</option>
						<option v-for="item in questions" :key="item.id" :value="item.id">
							{{ questionLabel(item, locale) }}
						</option>
					</select>
				</div>
				<div class="col-sm-4">
					<label class="form-label small mb-1" :for="`condition-operator-${depth}`">Opérateur</label>
					<select :id="`condition-operator-${depth}`" :value="condition.operator ?? ''"
						class="form-select form-select-sm" @change="changeOperator">
						<option v-for="operator in operators" :key="operator.value" :value="operator.value">
							{{ operator.label }}
						</option>
					</select>
				</div>
				<div v-if="needsValue && !isBetween" class="col-sm-3">
					<label class="form-label small mb-1">Valeur</label>
					<FormConditionValueInput :question="question" :mode="listMode ? 'list' : 'single'"
						:model-value="condition.value" :locale="locale" @update:model-value="setValue" />
				</div>
			</div>

			<div v-if="isBetween" class="row g-1 mt-1">
				<div class="col-sm-6">
					<label class="form-label small mb-1">Minimum</label>
					<FormConditionValueInput :question="question" mode="single"
						:model-value="range.min" :locale="locale" @update:model-value="setRangeMin" />
				</div>
				<div class="col-sm-6">
					<label class="form-label small mb-1">Maximum</label>
					<FormConditionValueInput :question="question" mode="single"
						:model-value="range.max" :locale="locale" @update:model-value="setRangeMax" />
				</div>
			</div>

			<div v-if="depth === 0 && depth < maxDepth" class="mt-1">
				<!-- À la racine, aucun bouton de suppression n'héberge l'action. -->
				<button type="button" class="btn btn-sm btn-outline-secondary"
					title="Grouper avec une autre condition"
					aria-label="Grouper avec une autre condition" @click="wrapInGroup">
					<i class="fa-solid fa-layer-group" aria-hidden="true"></i>
				</button>
			</div>
		</template>

		<template v-else>
			<div class="d-flex flex-wrap gap-2 align-items-center">
				<select :value="kind" class="form-select form-select-sm w-auto" aria-label="Type de groupe"
					@change="changeGroupType">
					<option value="all">Toutes les conditions</option>
					<option value="any">Au moins une condition</option>
					<option value="not">Négation</option>
				</select>
				<button v-if="kind !== 'not'" type="button" class="btn btn-sm btn-outline-secondary"
					@click="addCondition">
					+ Condition
				</button>
				<button v-if="kind !== 'not' && depth < maxDepth" type="button"
					class="btn btn-sm btn-outline-secondary" @click="addGroup">
					+ Groupe
				</button>
			</div>

			<div v-if="kind === 'not'" class="mt-2 ms-3 border-start ps-2">
				<FormConditionGroupEditor :condition="condition.not" :questions="questions" :locale="locale"
					:depth="depth + 1" :max-depth="maxDepth" />
			</div>

			<div v-else class="mt-2">
				<div v-for="(child, index) in condition[kind]" :key="index"
					class="d-flex gap-1 align-items-start mb-2">
					<div class="flex-grow-1">
						<FormConditionGroupEditor :condition="child" :questions="questions" :locale="locale"
							:depth="depth + 1" :max-depth="maxDepth" />
					</div>
					<div class="d-flex flex-column gap-1">
						<button type="button" class="btn btn-sm btn-outline-danger" title="Supprimer cette condition"
							aria-label="Supprimer cette condition" @click="removeChild(index)">×</button>
						<button v-if="canGroupChild(child)" type="button" class="btn btn-sm btn-outline-secondary"
							title="Grouper avec une autre condition"
							aria-label="Grouper avec une autre condition" @click="groupChild(child)">
							<i class="fa-solid fa-layer-group" aria-hidden="true"></i>
						</button>
					</div>
				</div>
			</div>
		</template>
	</div>
</template>

<script>
import {
	isBetweenOperator,
	isListOperator,
	operatorNeedsValue,
	operatorOptions,
	questionLabel,
} from './conditionModel.js'
import FormConditionValueInput from './FormConditionValueInput.vue'

export default {
	name: 'FormConditionGroupEditor',
	components: { FormConditionValueInput },
	props: {
		condition: { type: Object, required: true },
		questions: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		depth: { type: Number, default: 0 },
		maxDepth: { type: Number, default: 4 },
	},
	computed: {
		kind() {
			if (Array.isArray(this.condition.all)) return 'all'
			if (Array.isArray(this.condition.any)) return 'any'
			if (this.condition.not && typeof this.condition.not === 'object') return 'not'
			return 'leaf'
		},
		question() {
			return this.questions.find(item => item.id === this.condition.question) ?? null
		},
		operators() {
			return operatorOptions(this.question)
		},
		needsValue() {
			return operatorNeedsValue(this.condition.operator)
		},
		isBetween() {
			return isBetweenOperator(this.condition.operator)
		},
		listMode() {
			return this.question?.type === 'form.question.checkbox' || isListOperator(this.condition.operator)
		},
		range() {
			const value = this.condition.value
			return value && typeof value === 'object' && !Array.isArray(value) ? value : { min: null, max: null }
		},
	},
	created() {
		if (this.kind === 'not' && (!this.condition.not || typeof this.condition.not !== 'object')) {
			this.condition.not = this.newLeaf()
		}
	},
	methods: {
		questionLabel,
		newLeaf() {
			const question = this.questions[0]
			return {
				question: question?.id ?? '',
				operator: 'is_not_empty',
			}
		},
		changeQuestion(event) {
			this.condition.question = event.target.value
			const nextQuestion = this.question
			const valid = operatorOptions(nextQuestion).some(operator => operator.value === this.condition.operator)
			if (!valid) this.condition.operator = 'is_not_empty'
			this.clearValue()
		},
		changeOperator(event) {
			this.condition.operator = event.target.value
			this.clearValue()
		},
		clearValue() {
			delete this.condition.value
		},
		setValue(value) {
			this.condition.value = value
		},
		setRangeMin(value) {
			this.condition.value = { ...this.range, min: value }
		},
		setRangeMax(value) {
			this.condition.value = { ...this.range, max: value }
		},
		changeGroupType(event) {
			const type = event.target.value
			const children = this.kind === 'not'
				? [this.condition.not]
				: (Array.isArray(this.condition[this.kind]) ? this.condition[this.kind] : [])

			delete this.condition.all
			delete this.condition.any
			delete this.condition.not
			delete this.condition.question
			delete this.condition.operator
			delete this.condition.value

			if (type === 'not') {
				this.condition.not = children.find(Boolean) ?? this.newLeaf()
				return
			}

			const kept = children.filter(child => child && typeof child === 'object')
			this.condition[type] = kept.length ? kept : [this.newLeaf()]
		},
		wrapInGroup() {
			const leaf = { ...this.condition }
			delete this.condition.question
			delete this.condition.operator
			delete this.condition.value
			this.condition.all = [leaf]
		},
		isLeaf(condition) {
			return !condition || (!Array.isArray(condition.all)
				&& !Array.isArray(condition.any)
				&& (!condition.not || typeof condition.not !== 'object'))
		},
		canGroupChild(child) {
			return this.depth + 1 < this.maxDepth && this.isLeaf(child)
		},
		groupChild(child) {
			if (!this.canGroupChild(child)) return

			const leaf = { ...child }
			delete child.question
			delete child.operator
			delete child.value
			child.all = [leaf]
		},
		addCondition() {
			this.condition[this.kind].push(this.newLeaf())
		},
		addGroup() {
			this.condition[this.kind].push({ all: [this.newLeaf()] })
		},
		removeChild(index) {
			this.condition[this.kind].splice(index, 1)
			if (this.condition[this.kind].length === 0) this.condition[this.kind].push(this.newLeaf())
		},
	},
}
</script>

<style scoped>
.form-condition-group--nested {
	padding: .4rem .5rem;
	background: var(--bs-tertiary-bg, #f8f9fa);
	border-radius: .35rem;
}
</style>
