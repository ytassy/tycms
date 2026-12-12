import assert from 'node:assert/strict'
import { test } from 'node:test'
import { createApplicationContext, getPageApplication } from '../src/application/context.js'
import { useAppStore } from '../src/stores/app.js'

const bindAppStore = (application) => {
	application.stores.useAppStore = useAppStore.get({}, application)
	return application.bindStore(application.stores.useAppStore)
}

test('chaque contexte porte sa propre Pinia', () => {
	const first = createApplicationContext({})
	const second = createApplicationContext({})

	assert.notEqual(first.pinia, second.pinia)

	bindAppStore(first).showModaleWait()

	assert.equal(bindAppStore(second).modalWaitVisible, false)
})

test('un contexte résout ses stores sans Pinia active', () => {
	const application = createApplicationContext({})
	const definition = useAppStore.get({}, application)
	application.stores.useAppStore = definition

	// Aucune Pinia « active » n'est définie : bindStore doit suffire.
	const store = application.bindStore(definition)
	store.showModaleWait()

	assert.equal(application.bindStore(definition).modalWaitVisible, true)
})

test('getPageApplication partage un contexte unique', () => {
	assert.equal(getPageApplication({}), getPageApplication({}))
})
