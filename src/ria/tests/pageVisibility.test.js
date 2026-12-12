import { pageCatalogue } from './fixtures/pageCatalogue.js'
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { hiddenAtViewport, visibleInCanvas, visibleInLocale } from '../src/components/administrator/pages/pageVisibility.js'

test('la visibilité de la page suit les langues sélectionnées', () => {
	const node = languages => ({ props: { common: { languages } } })

	assert.equal(visibleInLocale({ props: {} }, 'fr'), true)
	assert.equal(visibleInLocale(node([]), 'en'), true)
	assert.equal(visibleInLocale(node(['fr']), 'fr'), true)
	assert.equal(visibleInLocale(node(['fr']), 'en'), false)
	assert.equal(visibleInLocale(node(null), 'fr'), false)
})

test('les tailles masquées suivent le format sélectionné', () => {
	const node = hidden => ({ props: { common: { hidden_at: hidden } } })

	assert.equal(hiddenAtViewport(node(['lg']), 'md'), false)
	assert.equal(hiddenAtViewport(node(['lg']), 'lg'), true)
	assert.equal(hiddenAtViewport(node(['lg']), 'xl'), true)
	assert.equal(hiddenAtViewport(node(['sm']), 'md'), true)
	assert.equal(hiddenAtViewport(node(['sm']), 'xs'), false)
	assert.equal(hiddenAtViewport(node([]), 'lg'), false)
	assert.equal(hiddenAtViewport(node(['inconnue']), 'lg'), false)
	assert.equal(hiddenAtViewport({ props: {} }, 'lg'), false)
})

test('le mode conditions peut ignorer visible, langues et tailles', () => {
	const node = { props: { common: { visible: false, languages: ['en'], hidden_at: ['lg'] } } }

	assert.equal(visibleInCanvas(node, 'fr', 'lg', true), false)
	assert.equal(visibleInCanvas(node, 'fr', 'lg', false), true)
	assert.equal(visibleInCanvas({ props: { common: { languages: ['en'] } } }, 'fr', 'md', true), false)
	assert.equal(visibleInCanvas({ props: { common: { hidden_at: ['md'] } } }, 'fr', 'md', true), false)
	assert.equal(visibleInCanvas({ props: { common: { hidden_at: ['md'] } } }, 'fr', 'sm', true), true)
})

test('le masquage manuel reste distinct du filtre de langue du canevas', async () => {
	const { isNodeHidden } = await import('../src/components/administrator/pages/pageVisibility.js')
	const node = { props: { common: { visible: false } } }
	assert.equal(isNodeHidden(node), true)
	assert.equal(visibleInLocale(node, 'fr'), true)
	assert.equal(isNodeHidden({ props: {} }), false)
	node.props.common.visible = true
	node.props.common.languages = ['en']
	assert.equal(isNodeHidden(node), false)
	assert.equal(visibleInLocale(node, 'fr'), false)
})

test('les commandes de visibilité restent dans le brouillon et respectent les états verrouillés', async () => {
	const { createPinia, setActivePinia } = await import('pinia')
	const { useAdminPagesStore } = await import('../src/stores/admin_pages.js')
	const { createItem, collectNodes } = await import('../src/components/administrator/pages/pageEditorModel.js')
	setActivePinia(createPinia())
	const store = useAdminPagesStore.get(null, {})()
    store.components = pageCatalogue
	const row = createItem('core.row')
	row.zones.columns[0].items.push(createItem('core.tabs'), createItem('core.accordion'), createItem('core.heading'))
	store.current = { id: 7, canEdit: true, type: 2, data: { items: [row] } }
	store.baseline = JSON.stringify(store.current)
	const original = JSON.stringify(store.current.data)
	const nodes = collectNodes(store.current.data)
	for (const { node } of nodes) {
		assert.equal(store.setNodeVisibility(node.id, false), true)
		assert.equal(node.props.common.visible, false)
	}
	assert.equal(store.isDirty, true)
	for (const { node } of nodes) assert.equal(store.setNodeVisibility(node.id, true), true)
	assert.equal(JSON.stringify(store.current.data), original)
	assert.equal(store.isDirty, false)
	store.saving = true
	assert.equal(store.setNodeVisibility(row.id, false), false)
	assert.equal(store.removeNode(row.id), false)
	assert.equal(store.moveSibling(row.zones.columns[0].items[1].id, -1), false)
	store.saving = false
	store.current.canEdit = false
	assert.equal(store.setNodeVisibility(row.id, false), false)
	store.current.canEdit = true
	assert.equal(store.setNodeVisibility(row.id, 'false'), false)
	assert.equal(store.setNodeVisibility('absent', false), false)
})

test('les modes du canevas ont les valeurs par défaut demandées', async () => {
	const { createPinia, setActivePinia } = await import('pinia')
	const { useAdminPagesStore } = await import('../src/stores/admin_pages.js')
	setActivePinia(createPinia())
	const store = useAdminPagesStore.get(null, {})()

	assert.equal(store.showOutlines, true)
	assert.equal(store.applyConditions, false)
	assert.equal(store.showSpacing, false)
	store.setOutlines(false)
	store.setConditions(true)
	assert.equal(store.showOutlines, false)
	assert.equal(store.applyConditions, true)
	store.setOutlines(1)
	store.setConditions(0)
	assert.equal(store.showOutlines, true)
	assert.equal(store.applyConditions, false)
	assert.equal(store.spacingVisible, false)
	store.setSpacing(true)
	assert.equal(store.showSpacing, true)
	assert.equal(store.showOutlines, true)
	assert.equal(store.spacingVisible, true)
	store.setOutlines(false)
	assert.equal(store.showSpacing, true)
	assert.equal(store.spacingVisible, true)
	store.setOutlines(true)
	assert.equal(store.showSpacing, true)
	assert.equal(store.spacingVisible, true)
	store.setSpacing(0)
	assert.equal(store.showSpacing, false)
	assert.equal(store.spacingVisible, false)
})
