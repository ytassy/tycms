import { defineStore } from 'pinia'

export const useAdminRedirectsStore = {
	get(vueApp, application) {
		return defineStore('admin_redirects', {
			state: () => ({ items: [], spaceId: null, canManage: false, loading: false, busy: false, error: '' }),
			actions: {
				async load() {
					this.loading = true
					this.error = ''
					try {
						const response = await application.api.get('/administrator/api/redirects')
						if (!response || !Array.isArray(response.items) || typeof response.canManage !== 'boolean') {
							throw new Error('Réponse invalide du serveur : les redirections n’ont pas pu être vérifiées.')
						}
						this.items = response.items
						this.spaceId = Number.isInteger(response.spaceId) ? response.spaceId : null
						this.canManage = response.canManage === true
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de charger les redirections.'
					} finally {
						this.loading = false
					}
				},
				async save(payload) {
					if (this.busy) return false
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.post('/administrator/api/redirects/save', payload)
						if (!response || !Number.isInteger(response.id) || !response.item || response.item.id !== response.id) {
							throw new Error('Le serveur n’a pas confirmé l’enregistrement de la redirection.')
						}
						await this.load()
						if (this.error) return false
						return true
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'La redirection n’a pas pu être enregistrée.'
						return false
					} finally {
						this.busy = false
					}
				},
				async remove(id) {
					if (this.busy) return false
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.post('/administrator/api/redirects/delete', { id })
						if (!response || response.deleted !== true) {
							throw new Error('Le serveur n’a pas confirmé la suppression de la redirection.')
						}
						await this.load()
						return !this.error
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'La redirection n’a pas pu être supprimée.'
						return false
					} finally {
						this.busy = false
					}
				},
			},
		})
	},
}
