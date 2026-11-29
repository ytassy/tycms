import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	ensureCaptchaWithSubmit,
	ensureQuestionTechnicalNames,
	moveSubmitToLastPage,
} from '../src/components/administrator/forms/formStructure.js'

const page = (...sections) => ({ id: 'page-1', kind: 'page', title: '', sections })
const section = (id, ...elements) => ({ id, kind: 'section', title: '', show_title: false, elements })
const element = (id, type, extra = {}) => ({
	id,
	kind: type.startsWith('form.technical') ? 'technical' : 'question',
	type,
	config: {},
	ui: {},
	...extra,
})

test('le captcha isolé rejoint le bouton de soumission', () => {
	const submit = element('submit', 'form.technical.submit')
	const captcha = element('captcha', 'form.technical.captcha')
	const content = { pages: [page(section('s1', submit), section('s2', captcha))] }

	assert.equal(ensureCaptchaWithSubmit(content), true)
	assert.deepEqual(
		content.pages[0].sections[0].elements.map(candidate => candidate.type),
		['form.technical.captcha', 'form.technical.submit'],
	)
	assert.deepEqual(content.pages[0].sections[1].elements, [])
})

test('le captcha placé après le bouton est remonté', () => {
	const submit = element('submit', 'form.technical.submit')
	const captcha = element('captcha', 'form.technical.captcha')
	const content = { pages: [page(section('s1', submit, captcha))] }

	assert.equal(ensureCaptchaWithSubmit(content), true)
	assert.deepEqual(
		content.pages[0].sections[0].elements.map(candidate => candidate.type),
		['form.technical.captcha', 'form.technical.submit'],
	)
})

test('un captcha déjà placé avant le bouton reste intact', () => {
	const captcha = element('captcha', 'form.technical.captcha')
	const submit = element('submit', 'form.technical.submit')
	const content = { pages: [page(section('s1', captcha, submit))] }

	assert.equal(ensureCaptchaWithSubmit(content), false)
	assert.deepEqual(
		content.pages[0].sections[0].elements.map(candidate => candidate.id),
		['captcha', 'submit'],
	)
})

test('un nom technique stable est généré pour les questions anciennes', () => {
	const question = element('3f2a1b2c-0000-4000-8000-000000000000', 'form.question.text', {
		technical_name: null,
	})
	const named = element('named', 'form.question.text', { technical_name: 'question_existing' })
	const content = { pages: [page(section('s1', question, named))] }

	assert.equal(ensureQuestionTechnicalNames(content), true)
	assert.equal(question.technical_name, 'question_3f2a1b2c')
	assert.equal(named.technical_name, 'question_existing')
	assert.equal(ensureQuestionTechnicalNames(content), false)
})

test('le déplacement du bouton emporte le captcha', () => {
	const captcha = element('captcha', 'form.technical.captcha')
	const submit = element('submit', 'form.technical.submit')
	const content = { pages: [page(section('s1', captcha, submit), section('s2'))] }

	moveSubmitToLastPage(content)
	assert.deepEqual(
		content.pages[0].sections[1].elements.map(candidate => candidate.type),
		['form.technical.captcha', 'form.technical.submit'],
	)
	assert.deepEqual(content.pages[0].sections[0].elements, [])
})
