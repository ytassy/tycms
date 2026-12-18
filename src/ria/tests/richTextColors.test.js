import assert from 'node:assert/strict'
import test from 'node:test'
import { richTextColorPalette } from '../src/components/common/RichTextEditor/richTextColors.js'

test('la palette conserve les références de template et les couleurs fixes', () => {
	const palette = richTextColorPalette([
		{ variable: '--Brand_Color', label: 'Marque' }, { variable: '--bs-body-bg', label: 'Fond' },
	], [
		{ variable: '--Brand_Color', color: '#1A6B6B' }, { variable: '--bs-body-bg', color: '#FFFFFF' },
	])
	assert.deepEqual(palette.templateEntries.slice(0, 2), [
		{ value: 'var(--Brand_Color)', label: 'Marque (template)', preview: '#1A6B6B' },
		{ value: 'var(--bs-body-bg)', label: 'Fond (template)', preview: '#FFFFFF' },
	])
	assert.equal(palette.nativeColors.length, 22)
	assert.ok(palette.nativeColors.includes('#000000'))
	assert.ok(palette.nativeColors.includes('#FFFFFF'))
	assert.deepEqual(palette.pickerColors, {
		template: ['var(--Brand_Color)', 'var(--bs-body-bg)'],
		palette: palette.nativeColors,
	})
	assert.deepEqual(palette.variables, [
		{ name: '--Brand_Color', value: '#1A6B6B' },
		{ name: '--bs-body-bg', value: '#FFFFFF' },
	])
})

test('un catalogue absent laisse la palette native seule', () => {
	for (const catalogue of [undefined, null, [], {}, [{ variable: 'invalid', label: 'Invalide' }]]) {
		const palette = richTextColorPalette(catalogue)
		assert.deepEqual(palette.templateEntries, [])
		assert.equal(palette.nativeColors.length, 22)
		assert.deepEqual(palette.pickerColors, palette.nativeColors)
		assert.deepEqual(palette.variables, [])
	}
})

test('les variables refusent les noms ou valeurs CSS injectés et les doublons', () => {
	const palette = richTextColorPalette([
		{ variable: '--brand', label: 'Marque' },
		{ variable: '--brand', label: 'Doublon' },
		{ variable: '--bad);color:red', label: 'Injection' },
	], [
		{ variable: '--brand', color: '#fff;}</style><script>alert(1)</script>' },
		{ variable: '--other', color: '#FFFFFF' },
		{ variable: '--brand', color: '#FFFFFF\n' },
	])
	assert.deepEqual(palette.templateEntries, [{ value: 'var(--brand)', label: 'Marque (template)', preview: '#CED4D9' }])
	assert.deepEqual(palette.variables, [])
})
