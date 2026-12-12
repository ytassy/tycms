import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	loadPageDisplayModes,
	pageDisplayModeDefaults,
	pageDisplayModesStorageKey,
	savePageDisplayModes,
} from '../src/components/administrator/pages/pageDisplayModes.js'

function memoryStorage(initial = null) {
	let value = initial
	return {
		get value() { return value },
		getItem(key) { return key === pageDisplayModesStorageKey ? value : null },
		setItem(key, next) { if (key === pageDisplayModesStorageKey) value = next },
	}
}

test('les modes du canevas reprennent les défauts sans stockage', () => {
	assert.deepEqual(loadPageDisplayModes(null), { ...pageDisplayModeDefaults })
	assert.deepEqual(loadPageDisplayModes(memoryStorage()), { ...pageDisplayModeDefaults })
})

test('les modes enregistrés sont relus et les autres valeurs sont ignorées', () => {
	const storage = memoryStorage()
	savePageDisplayModes({ showOutlines: false, applyConditions: true, showSpacing: true, autre: 'x' }, storage)

	assert.deepEqual(JSON.parse(storage.value), {
		showOutlines: false, applyConditions: true, showSpacing: true,
	})
	assert.deepEqual(loadPageDisplayModes(storage), {
		showOutlines: false, applyConditions: true, showSpacing: true,
	})
})

test('une valeur absente ou invalide retombe sur son défaut', () => {
	const storage = memoryStorage(JSON.stringify({
		showOutlines: 'non', applyConditions: true, showSpacing: null,
	}))

	assert.deepEqual(loadPageDisplayModes(storage), {
		showOutlines: pageDisplayModeDefaults.showOutlines,
		applyConditions: true,
		showSpacing: pageDisplayModeDefaults.showSpacing,
	})
})

test('un stockage corrompu ou indisponible ne casse pas l’éditeur', () => {
	assert.deepEqual(loadPageDisplayModes(memoryStorage('{invalide')), { ...pageDisplayModeDefaults })

	const failing = {
		getItem() { throw new Error('refusé') },
		setItem() { throw new Error('refusé') },
	}
	assert.deepEqual(loadPageDisplayModes(failing), { ...pageDisplayModeDefaults })
	assert.doesNotThrow(() => savePageDisplayModes({ showOutlines: false }, failing))
})
