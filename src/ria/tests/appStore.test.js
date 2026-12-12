import assert from 'node:assert/strict'
import { test } from 'node:test'
import { createPinia } from 'pinia'
import { useAppStore } from '../src/stores/app.js'

const createStore = () => {
	const pinia = createPinia()
	const definition = useAppStore.get({}, {})
	return definition(pinia)
}

test('une nouvelle question abandonne l’attente précédente en false', async () => {
	const store = createStore()
	const first = store.askYesNo('Première question ?')
	const second = store.askYesNo('Deuxième question ?')

	assert.equal(await first, false)
	assert.equal(store.modalQuestionText, 'Deuxième question ?')

	store.answerQuestion(true)
	assert.equal(await second, true)
})

test('hideModaleQuestion résout l’attente en cours en false', async () => {
	const store = createStore()
	const answer = store.askYesNo('Supprimer ?')

	store.hideModaleQuestion()

	assert.equal(await answer, false)
	assert.equal(store.modalQuestionText, null)
	assert.equal(store.modalQuestionCallback, null)
})

test('un texte absent ne crée pas d’attente', async () => {
	const store = createStore()

	assert.equal(await store.askYesNo(null), false)
	assert.equal(store.modalQuestionText, null)
	assert.equal(store.modalQuestionCallback, null)
})
