import assert from 'node:assert/strict'
import { test } from 'node:test'

function storeWithApi() {
	return import('pinia').then(async ({ createPinia, setActivePinia }) => {
		const { useAdminPagesStore } = await import('../src/stores/admin_pages.js')
		const calls = []
		const application = {
			api: {
				async post(url, payload, file, options) {
					calls.push({ url, payload, options })
					if (url === '/administrator/api/pages/create') return { page: { id: 12 } }
					throw new Error(`Appel inattendu : ${url}`)
				},
				async get() { return { spaces: [], pages: [], components: [] } },
			},
		}
		setActivePinia(createPinia())
		return { store: useAdminPagesStore.get(null, application)(), calls }
	})
}

test('createPage envoie un document vide pour une page visuelle', async () => {
	const { store, calls } = await storeWithApi()
	const page = await store.createPage({ name: 'Accueil', spaceId: 3, type: 2 })
	const create = calls.find(call => call.url.endsWith('/pages/create'))

	assert.equal(page.id, 12)
	assert.equal(create.payload.data.space_id, 3)
	assert.equal(create.payload.data.type, 2)
	assert.deepEqual(create.payload.data.data, { version: 3, container: { fluid: false }, items: [] })
	assert.deepEqual(create.options, { silent: true })
})

test('createPage laisse data vide pour une page HTML brut', async () => {
	const { store, calls } = await storeWithApi()
	await store.createPage({ name: 'Brut', spaceId: 4, type: 1 })
	const create = calls.find(call => call.url.endsWith('/pages/create'))

	assert.equal(create.payload.data.type, 1)
	assert.equal(create.payload.data.data, null)
	assert.equal(create.payload.data.raw_html, '')
})
