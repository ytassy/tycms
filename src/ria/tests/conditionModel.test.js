import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	collectControllableTargets,
	collectReadableQuestions,
	operatorOptions,
	parseList,
	valueModeForQuestion,
} from '../src/components/administrator/forms/conditions/conditionModel.js'

const content = {
	pages: [{
		id: 'page-1',
		title: 'Page',
		sections: [{
			id: 'section-1',
			title: 'Section',
			elements: [
				{ id: 'q-text', kind: 'question', type: 'form.question.text', label: 'Texte' },
				{ id: 'q-hidden-fixed', kind: 'question', type: 'form.question.hidden', config: { source: 'fixed' } },
				{ id: 'q-hidden-controlled', kind: 'question', type: 'form.question.hidden', config: { source: 'controlled' } },
				{ id: 'q-check', kind: 'question', type: 'form.question.checkbox', label: 'Cases' },
			],
		}],
	}],
}

test('les questions lisibles excluent les champs cachés', () => {
	assert.deepEqual(collectReadableQuestions(content).map(question => question.id), ['q-text', 'q-check'])
})

test('les cibles contrôlables gardent uniquement un champ caché contrôlé', () => {
	assert.deepEqual(
		collectControllableTargets(content).map(question => question.id),
		['q-text', 'q-hidden-controlled', 'q-check'],
	)
})

test('les opérateurs suivent le type de question', () => {
	const checkbox = operatorOptions({ type: 'form.question.checkbox' }).map(operator => operator.value)
	assert.deepEqual(checkbox, ['is_empty', 'is_not_empty', 'contains_any', 'contains_all', 'excludes'])

	const number = operatorOptions({ type: 'form.question.number' }).map(operator => operator.value)
	assert.ok(number.includes('between'))
	assert.ok(!number.includes('contains'))
})

test('les valeurs de liste sont converties selon le type', () => {
	assert.deepEqual(parseList('1, 2, 3', { type: 'form.question.number' }), [1, 2, 3])
	assert.deepEqual(parseList('a, b', { type: 'form.question.text' }), ['a', 'b'])
	assert.equal(valueModeForQuestion({ type: 'form.question.checkbox' }), 'list')
	assert.equal(valueModeForQuestion({ type: 'form.question.number' }), 'number')
	assert.equal(valueModeForQuestion({ type: 'form.question.legal' }), 'boolean')
})
