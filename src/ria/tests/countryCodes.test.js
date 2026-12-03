import assert from 'node:assert/strict'
import { test } from 'node:test'
import { COUNTRY_CODES, countryOptions } from '../src/components/features/form/countryCodes.js'

test('la liste contient les codes ISO et un libellé français', () => {
	assert.ok(COUNTRY_CODES.length >= 240)
	assert.ok(COUNTRY_CODES.includes('FR'))

	const options = countryOptions('fr')
	assert.equal(options.find(option => option.code === 'FR')?.label, 'France')
})

test('les libellés sont triés dans la locale demandée', () => {
	const options = countryOptions('fr')
	const labels = options.map(option => option.label)

	assert.equal(options[0]?.label, 'Afghanistan')
	assert.deepEqual(labels, [...labels].sort((left, right) => left.localeCompare(right, 'fr')))
})
