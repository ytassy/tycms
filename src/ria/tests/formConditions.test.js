import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { evaluateCondition, evaluateRules, normalizeAnswersForConditions } from '../src/components/features/form/formConditions.js'

const fixtures = JSON.parse(readFileSync(new URL('./fixtures/formConditions.json', import.meta.url), 'utf8'))

test('le moteur Vue reproduit les mêmes fixtures que le moteur PHP', () => {
	for (const fixture of fixtures.cases) {
		const result = evaluateRules(fixture.content, fixture.answers)

		assert.deepStrictEqual(result.visibility, fixture.expected.visibility, fixture.name)
		assert.deepStrictEqual(result.controlled, fixture.expected.controlled, fixture.name)
	}
})

test('les valeurs vides et les types suivent le contrat', () => {
	assert.equal(evaluateCondition({ question: 'q', operator: 'is_empty' }, { q: null }), true)
	assert.equal(evaluateCondition({ question: 'q', operator: 'is_empty' }, { q: '' }), true)
	assert.equal(evaluateCondition({ question: 'q', operator: 'is_empty' }, { q: [] }), true)
	assert.equal(evaluateCondition({ question: 'q', operator: 'is_empty' }, { q: 0 }), false)
	assert.equal(evaluateCondition({ question: 'q', operator: 'is_empty' }, { q: false }), false)
	assert.equal(evaluateCondition({ question: 'q', operator: 'is_empty' }, { q: '0' }), false)
	assert.equal(evaluateCondition({ question: 'q', operator: 'eq', value: 1 }, { q: 1 }), true)
	assert.equal(evaluateCondition({ question: 'q', operator: 'eq', value: '1' }, { q: 1 }), false)
	assert.equal(evaluateCondition({
		question: 'q', operator: 'between', value: { min: 2, max: 4 },
	}, { q: 3 }), true)
	assert.equal(evaluateCondition({
		question: 'q', operator: 'between', value: { min: 2, max: 4 },
	}, { q: 5 }), false)
})

test('les groupes et les opérateurs de liste sont identiques à PHP', () => {
	const answers = { a: 'x', list: ['y', 'z'] }

	assert.equal(evaluateCondition({ all: [
		{ question: 'a', operator: 'eq', value: 'x' },
		{ question: 'list', operator: 'contains_all', value: ['z'] },
	] }, answers), true)
	assert.equal(evaluateCondition({ any: [
		{ question: 'a', operator: 'eq', value: 'non' },
		{ question: 'list', operator: 'contains_any', value: ['z'] },
	] }, answers), true)
	assert.equal(evaluateCondition({ not: { question: 'a', operator: 'eq', value: 'non' } }, answers), true)
})

test('les réponses sont normalisées avant les conditions', () => {
	const content = {
		pages: [{ id: 'page-1', sections: [{ id: 'section-1', elements: [
			{ id: 'q-text', kind: 'question', type: 'form.question.text' },
			{ id: 'q-color', kind: 'question', type: 'form.question.color' },
			{ id: 'q-country', kind: 'question', type: 'form.question.country' },
			{ id: 'q-number', kind: 'question', type: 'form.question.number' },
		] }] }],
		rules: [],
	}

	const normalized = normalizeAnswersForConditions(content, {
		'q-text': '  Jean  ',
		'q-color': ' #AABBCC ',
		'q-country': ' fr ',
		'q-number': '4',
	})

	assert.equal(normalized['q-text'], 'Jean')
	assert.equal(normalized['q-color'], '#aabbcc')
	assert.equal(normalized['q-country'], 'FR')
	assert.equal(normalized['q-number'], 4)
})
