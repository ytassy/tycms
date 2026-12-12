import assert from 'node:assert/strict'
import { test } from 'node:test'

test('les champs d’espacement restent dans le brouillon et respectent les gardes', async () => {
	const { createPinia, setActivePinia } = await import('pinia')
	const { useAdminPagesStore } = await import('../src/stores/admin_pages.js')
	setActivePinia(createPinia())
	const store = useAdminPagesStore.get(null, {})()
	const row = { id: 'row_1', type: 'core.row', props: {}, zones: {} }

	store.current = { id: 7, canEdit: true, type: 2, data: { items: [row] } }
	store.baseline = JSON.stringify(store.current)

	assert.equal(store.setNodeStyleField(row.id, 'margin_top', '12px'), true)
	assert.equal(row.props.common.style.margin_top, '12px')
	assert.equal(store.isDirty, true)
	assert.equal(store.setNodeStyleField(row.id, 'padding_left', '8px'), true)
	assert.equal(store.setNodeStyleField(row.id, 'margin_top', null), true)
	assert.equal('margin_top' in row.props.common.style, false)
	assert.equal(store.setNodeStyleField(row.id, 'padding_left', ''), true)
	assert.equal(row.props.common, undefined)

	store.saving = true
	assert.equal(store.setNodeStyleField(row.id, 'margin_top', '4px'), false)
	store.saving = false
	store.current.canEdit = false
	assert.equal(store.setNodeStyleField(row.id, 'margin_top', '4px'), false)
	store.current.canEdit = true
	assert.equal(store.setNodeStyleField(row.id, 'color', '#fff'), false)
	assert.equal(store.setNodeStyleField('absent', 'margin_top', '4px'), false)
})
