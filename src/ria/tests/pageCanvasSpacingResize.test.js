import assert from 'node:assert/strict'
import { test } from 'node:test'
import { spacingValueFromDrag } from '../src/components/administrator/pages/pageCanvasSpacingResize.js'

test('le glissement des marges suit le bord extérieur', () => {
	assert.equal(spacingValueFromDrag({ kind: 'margin', side: 'top', startValue: 20, dx: 0, dy: -12 }), 32)
	assert.equal(spacingValueFromDrag({ kind: 'margin', side: 'bottom', startValue: 20, dx: 0, dy: 12 }), 32)
	assert.equal(spacingValueFromDrag({ kind: 'margin', side: 'left', startValue: 20, dx: -12, dy: 0 }), 32)
	assert.equal(spacingValueFromDrag({ kind: 'margin', side: 'right', startValue: 20, dx: 12, dy: 0 }), 32)
})

test('le glissement des paddings suit le bord intérieur', () => {
	assert.equal(spacingValueFromDrag({ kind: 'padding', side: 'top', startValue: 20, dx: 0, dy: 12 }), 32)
	assert.equal(spacingValueFromDrag({ kind: 'padding', side: 'bottom', startValue: 20, dx: 0, dy: -12 }), 32)
	assert.equal(spacingValueFromDrag({ kind: 'padding', side: 'left', startValue: 20, dx: 12, dy: 0 }), 32)
	assert.equal(spacingValueFromDrag({ kind: 'padding', side: 'right', startValue: 20, dx: -12, dy: 0 }), 32)
})

test('les valeurs restent positives, entières et bornées', () => {
	assert.equal(spacingValueFromDrag({ kind: 'margin', side: 'top', startValue: 4, dx: 0, dy: 100 }), 0)
	assert.equal(spacingValueFromDrag({ kind: 'padding', side: 'left', startValue: 3, dx: 4, dy: 0 }), 7)
	assert.equal(spacingValueFromDrag({ kind: 'padding', side: 'left', startValue: 3, dx: 4, dy: 0, step: 10 }), 10)
	assert.equal(spacingValueFromDrag({ kind: 'margin', side: 'top', startValue: 9990, dx: 0, dy: -100 }), 9999)
	assert.equal(spacingValueFromDrag({ kind: 'inconnu', side: 'top', startValue: 10, dx: 0, dy: 0 }), 0)
})
