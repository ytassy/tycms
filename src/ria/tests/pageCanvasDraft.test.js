import assert from 'node:assert/strict'
import { test } from 'node:test'
import { canvasDraft } from '../src/components/administrator/pages/pageCanvasDraft.js'

const document = () => ({
	version: 3,
	container: { fluid: false },
	items: [{
		id: 'row1', type: 'core.row', props: { common: { hidden_at: ['lg'] } },
		zones: { columns: [{
			id: 'col1', type: 'column', sizes: { xs: 12 },
			props: { common: { visible: false, languages: ['fr'], style: { margin_top: '12', color: '#fff' } } },
			items: [{
				id: 'text1', type: 'core.heading', props: { common: { style: { padding_left: '2px' } } }, zones: {},
			}],
		}] },
	}],
})

test('le brouillon API retire les styles invalides sans toucher au document', () => {
	const source = document()
	const sent = canvasDraft(source, { applyConditions: true })
	const column = sent.items[0].zones.columns[0]

	assert.deepEqual(column.props.common.style, { color: '#fff' })
	assert.deepEqual(source.items[0].zones.columns[0].props.common.style, { margin_top: '12', color: '#fff' })
	assert.equal(sent.items[0].zones.columns[0].items[0].props.common.style.padding_left, '2px')
})

test('les tailles masquées ne partent jamais dans l’iframe API', () => {
	const sent = canvasDraft(document(), { applyConditions: true })

	assert.equal('hidden_at' in sent.items[0].props.common, false)
})

test('le mode sans conditions retire aussi visible et langues', () => {
	const sent = canvasDraft(document(), { applyConditions: false })
	const common = sent.items[0].zones.columns[0].props.common

	assert.equal('visible' in common, false)
	assert.equal('languages' in common, false)
	assert.deepEqual(common.style, { color: '#fff' })
})

test('un document déjà propre est renvoyé sans copie', () => {
	const source = { version: 3, container: { fluid: false }, items: [{
		id: 'row1', type: 'core.row', props: { common: {} }, zones: { columns: [] },
	}] }

	assert.equal(canvasDraft(source, { applyConditions: true }), source)
	assert.equal(canvasDraft({ version: 3, container: {}, items: [] }, { applyConditions: false }).items.length, 0)
})
