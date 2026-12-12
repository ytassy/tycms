import assert from 'node:assert/strict'
import { test } from 'node:test'
import { spacingZones } from '../src/components/administrator/pages/pageCanvasSpacing.js'

test('les marges et paddings produisent des zones bleues et violettes', () => {
	const zones = spacingZones({ margin_top: '1rem', padding_right: '8px', border_top: '2px' })

	assert.deepEqual(zones, [
		{ key: 'margin-top', kind: 'margin', style: {
			left: '0', right: '0', bottom: 'calc(100% + 2px)', height: '1rem',
		} },
		{ key: 'padding-right', kind: 'padding', style: {
			right: '0', top: '0', bottom: '0', width: '8px',
		} },
	])
})

test('les bordures décalent les zones de marge hors du cadre', () => {
	const zones = spacingZones({ margin_top: '1rem', margin_left: '4px',
		border_top: '3px', border_left: '1px', border_right: '2px' })

	assert.deepEqual(zones[0], { key: 'margin-top', kind: 'margin', style: {
		left: 'calc(-1 * 1px)', right: 'calc(-1 * 2px)', bottom: 'calc(100% + 3px)', height: '1rem',
	} })
	assert.deepEqual(zones[1], { key: 'margin-left', kind: 'margin', style: {
		right: 'calc(100% + 1px)', width: '4px',
		top: 'calc(-1 * (3px + 1rem))', bottom: '0',
	} })
})

test('les zones de padding évitent de doubler l’opacité dans les coins', () => {
	const zones = spacingZones({ padding_top: '10px', padding_bottom: '2px',
		padding_left: '4px', padding_right: '6px' })

	assert.deepEqual(zones, [
		{ key: 'padding-top', kind: 'padding', style: { top: '0', left: '4px', right: '6px', height: '10px' } },
		{ key: 'padding-bottom', kind: 'padding', style: { bottom: '0', left: '4px', right: '6px', height: '2px' } },
		{ key: 'padding-left', kind: 'padding', style: { left: '0', top: '0', bottom: '0', width: '4px' } },
		{ key: 'padding-right', kind: 'padding', style: { right: '0', top: '0', bottom: '0', width: '6px' } },
	])
})

test('les valeurs nulles, négatives ou en pourcentage ne dessinent rien', () => {
	assert.deepEqual(spacingZones({ margin_left: '10%', padding_top: '10%' }), [])
	assert.deepEqual(spacingZones({ margin_top: '0', padding_left: '0px' }), [])
	assert.deepEqual(spacingZones({ margin_top: '-1rem', padding_left: '-1px' }), [])
	assert.deepEqual(spacingZones({ margin_top: 'n’importe quoi', padding_left: 4 }), [])
	assert.deepEqual(spacingZones(null), [])
	assert.deepEqual(spacingZones({}), [])
})
