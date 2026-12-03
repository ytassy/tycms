<template>
	<div>
		<h2 class="h5">Conditions</h2>
		<p class="text-body-secondary small">
			Les règles sont évaluées dans l’ordre affiché. La première action de visibilité et la première
			action de valeur sur une cible décident ; les suivantes sont ignorées. Une condition ne peut lire
			qu’une question toujours visible et non calculée.
		</p>

		<div v-if="globalErrors.length" class="alert alert-warning py-2">
			<div class="small fw-semibold mb-1">À corriger :</div>
			<ul class="mb-0 small">
				<li v-for="(error, index) in globalErrors" :key="index">
					{{ errorLabel(error) }} <span class="text-body-secondary">({{ error.path || 'règles' }})</span>
				</li>
			</ul>
		</div>

		<div v-for="(rule, index) in rules" :key="rule.id">
			<FormConditionRuleEditor :rule="rule" :content="content" :index="index" :total="rules.length"
				:locale="locale" :errors="errorsForRule(index)"
				@remove="removeRule(index)"
				@duplicate="duplicateRule(index)"
				@move="delta => moveRule(index, delta)" />
		</div>

		<div v-if="rules.length === 0" class="alert alert-info py-2">
			Aucune règle. Le formulaire reste entièrement visible.
		</div>

		<button type="button" class="btn btn-sm btn-primary" @click="addRule">+ Règle</button>
	</div>
</template>

<script>
import { collectReadableQuestions, conditionErrorMessage } from './conditions/conditionModel.js'
import FormConditionRuleEditor from './conditions/FormConditionRuleEditor.vue'

export default {
	name: 'FormConditionsPanel',
	components: { FormConditionRuleEditor },
	props: {
		content: { type: Object, required: true },
		locale: { type: String, default: 'fr' },
		errors: { type: Array, default: () => [] },
	},
	computed: {
		rules() { return Array.isArray(this.content.rules) ? this.content.rules : [] },
		questions() { return collectReadableQuestions(this.content) },
		globalErrors() {
			return this.errors.filter(error => !/^rules\.\d+\./.test(String(error?.path ?? '')))
		},
	},
	created() {
		if (!Array.isArray(this.content.rules)) this.content.rules = []
	},
	methods: {
		errorLabel(error) { return conditionErrorMessage(error?.code) },
		errorsForRule(index) {
			const prefix = `rules.${index}.`
			return this.errors.filter(error => String(error?.path ?? '').startsWith(prefix))
		},
		newRule() {
			const question = this.questions[0]
			return {
				id: crypto.randomUUID(),
				enabled: true,
				when: {
					all: [{
						question: question?.id ?? '',
						operator: 'is_not_empty',
					}],
				},
				then: [],
			}
		},
		addRule() {
			this.content.rules.push(this.newRule())
		},
		removeRule(index) {
			this.content.rules.splice(index, 1)
		},
		duplicateRule(index) {
			const clone = JSON.parse(JSON.stringify(this.content.rules[index]))
			clone.id = crypto.randomUUID()
			this.content.rules.splice(index + 1, 0, clone)
		},
		moveRule(index, delta) {
			const target = index + delta
			if (target < 0 || target >= this.content.rules.length) return
			const [rule] = this.content.rules.splice(index, 1)
			this.content.rules.splice(target, 0, rule)
		},
	},
}
</script>
