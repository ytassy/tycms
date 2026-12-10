<template>
	<div class="border rounded p-2 mb-2">
		<div class="d-flex flex-wrap gap-2 align-items-center mb-2">
			<div class="form-check form-switch mb-0">
				<input :id="`rule-enabled-${rule.id}`" v-model="rule.enabled" class="form-check-input" type="checkbox">
				<label class="form-check-label" :for="`rule-enabled-${rule.id}`">Active</label>
			</div>
			<strong class="me-auto">Règle {{ index + 1 }}</strong>
			<button type="button" class="btn btn-sm btn-outline-secondary" title="Monter la règle"
				aria-label="Monter la règle" :disabled="index === 0" @click="$emit('move', -1)">↑</button>
			<button type="button" class="btn btn-sm btn-outline-secondary" title="Descendre la règle"
				aria-label="Descendre la règle" :disabled="isLast" @click="$emit('move', 1)">↓</button>
			<button type="button" class="btn btn-sm btn-outline-secondary" @click="$emit('duplicate')">Dupliquer</button>
			<button type="button" class="btn btn-sm btn-outline-danger" @click="$emit('remove')">Supprimer</button>
		</div>

		<div v-if="errors.length" class="alert alert-warning py-2 mb-2">
			<div class="small fw-semibold mb-1">À corriger dans cette règle :</div>
			<ul class="mb-0 small">
				<li v-for="(error, errorIndex) in errors" :key="errorIndex">
					{{ errorLabel(error) }} <span class="text-body-secondary">({{ relativePath(error) }})</span>
				</li>
			</ul>
		</div>

		<h3 class="h6 mt-2">SI</h3>
		<FormConditionGroupEditor v-if="rule.when && typeof rule.when === 'object'" :condition="rule.when"
			:questions="questions" :locale="locale" />

		<h3 class="h6 mt-3">ALORS</h3>
		<div v-for="(action, actionIndex) in rule.then" :key="actionIndex">
			<FormConditionActionEditor :action="action" :content="content" :locale="locale"
				@remove="removeAction(actionIndex)" />
		</div>
		<button type="button" class="btn btn-sm btn-outline-secondary" @click="addAction">+ Action</button>
	</div>
</template>

<script>
import { collectReadableQuestions, collectTargets, conditionErrorMessage } from './conditionModel.js'
import FormConditionActionEditor from './FormConditionActionEditor.vue'
import FormConditionGroupEditor from './FormConditionGroupEditor.vue'

export default {
	name: 'FormConditionRuleEditor',
	components: { FormConditionActionEditor, FormConditionGroupEditor },
	props: {
		rule: { type: Object, required: true },
		content: { type: Object, required: true },
		index: { type: Number, required: true },
		total: { type: Number, required: true },
		locale: { type: String, default: 'fr' },
		errors: { type: Array, default: () => [] },
	},
	emits: ['remove', 'duplicate', 'move'],
	computed: {
		questions() { return collectReadableQuestions(this.content) },
		isLast() { return this.index >= this.total - 1 },
	},
	created() {
		if (!this.rule.id) this.rule.id = crypto.randomUUID()
		if (!Array.isArray(this.rule.then)) this.rule.then = []
		if (!this.rule.when || typeof this.rule.when !== 'object') {
			this.rule.when = {
				all: [{
					question: this.questions[0]?.id ?? '',
					operator: 'is_not_empty',
				}],
			}
		}
	},
	methods: {
		errorLabel(error) {
			return conditionErrorMessage(error?.code)
		},
		relativePath(error) {
			return String(error?.path ?? '').replace(new RegExp(`^rules\\.${this.index}\\.?`), '') || 'règle'
		},
		addAction() {
			const target = collectTargets(this.content, this.locale)[0]
			this.rule.then.push({ action: 'show', target: target?.id ?? '' })
		},
		removeAction(index) {
			this.rule.then.splice(index, 1)
		},
	},
}
</script>
