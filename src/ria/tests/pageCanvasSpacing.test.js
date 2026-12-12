import assert from 'node:assert/strict'
import { test } from 'node:test'
import { spacingHandleStyles, spacingZones } from '../src/components/administrator/pages/pageCanvasSpacing.js'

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

test('les poignées de marge forment un cadre à 6 px du bord extérieur', () => {
	const handles = spacingHandleStyles({ margin_top: '20px', margin_bottom: '10px', margin_left: '5px', padding_left: '12px' })
	const byKey = Object.fromEntries(handles.map(handle => [handle.key, handle]))

	assert.equal(handles.length, 8)
	assert.deepEqual(byKey['margin-top'].style, {
		top: 'calc(-6px - 20px)', left: 'calc(-6px - 5px)', right: '-6px', height: '6px',
	})
	assert.deepEqual(byKey['margin-bottom'].style, {
		bottom: 'calc(-6px - 10px)', left: 'calc(-6px - 5px)', right: '-6px', height: '6px',
	})
	assert.deepEqual(byKey['margin-left'].style, {
		left: 'calc(-6px - 5px)', top: 'calc(-1 * (20px))', bottom: 'calc(-1 * (10px))', width: '6px',
	})
	assert.deepEqual(byKey['padding-left'].style, { left: '12px', top: '0', bottom: '0', width: '6px' })
	assert.deepEqual(byKey['padding-top'].style, { top: '0', left: '0', right: '0', height: '6px' })
})

test('les quatre barres de marge existent même sans marge saisie', () => {
	const handles = spacingHandleStyles({})
	const margin = Object.fromEntries(handles.filter(handle => handle.kind === 'margin').map(handle => [handle.key, handle]))

	assert.equal(Object.keys(margin).length, 4)
	assert.equal(margin['margin-top'].style.top, '-6px')
	assert.equal(margin['margin-bottom'].style.bottom, '-6px')
	assert.equal(margin['margin-left'].style.left, '-6px')
	assert.equal(margin['margin-right'].style.right, '-6px')
})

test('les poignées de padding ignorent les pourcentages et retombent à zéro', () => {
	const handles = spacingHandleStyles({ padding_left: '10%' })
	const byKey = Object.fromEntries(handles.map(handle => [handle.key, handle]))

	assert.equal(byKey['padding-left'].style.left, '0')
})

test('la bordure est comprise dans le cadre extérieur de la marge', () => {
	const handles = spacingHandleStyles({
		margin_top: '10px', margin_bottom: '10px', margin_left: '10px', margin_right: '10px',
		border_top: '1px', border_bottom: '1px', border_left: '1px', border_right: '2px',
	})
	const byKey = Object.fromEntries(handles.map(handle => [handle.key, handle]))

	assert.equal(byKey['margin-top'].style.top, 'calc(-6px - 10px - 1px)')
	assert.equal(byKey['margin-top'].style.left, 'calc(-6px - 10px - 1px)')
	assert.equal(byKey['margin-top'].style.right, 'calc(-6px - 10px - 2px)')
	assert.equal(byKey['margin-left'].style.top, 'calc(-1 * (10px + 1px))')
	assert.equal(byKey['margin-left'].style.bottom, 'calc(-1 * (10px + 1px))')
})
