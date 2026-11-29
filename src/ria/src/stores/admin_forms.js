import { defineStore } from 'pinia'

/**
 * État de l'administration des formulaires.
 *
 * Le serveur reste seul juge des ACL et de la validation : le store transmet
 * les réponses telles quelles, y compris les erreurs 422 et 409 attendues.
 */
export const useAdminFormsStore = {
	get(vueApp, application) {
		return defineStore('admin_forms', {
			state: () => ({
				spaces: [],
				forms: [],
				types: [],
				loading: false,
				busy: false,
				error: '',
				current: null,
				validation: null,
				preflight: null,
			}),
			actions: {
				async load() {
					this.loading = true
					this.error = ''
					try {
						const response = await application.api.get('/administrator/api/forms')
						if (!response || !Array.isArray(response.forms) || !Array.isArray(response.spaces)) {
							throw new Error('Le serveur n’a pas renvoyé la liste des formulaires.')
						}
						this.spaces = response.spaces
						this.forms = response.forms
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de charger les formulaires.'
					} finally { this.loading = false }
				},
				async loadTypes() {
					if (this.types.length) return
					try {
						const response = await application.api.get('/administrator/api/forms/types')
						if (!response || !Array.isArray(response.types)) {
							throw new Error('Le serveur n’a pas renvoyé le catalogue des types.')
						}
						this.types = response.types
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de charger les types de question.'
					}
				},
				async open(formId) {
					this.busy = true
					this.error = ''
					this.validation = null
					this.preflight = null
					try {
						const response = await application.api.get(`/administrator/api/forms/${formId}`)
						this.apply(response)
						return true
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de charger ce formulaire.'
						return false
					} finally { this.busy = false }
				},
				async create(spaceId, title) {
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.post('/administrator/api/forms', { spaceId, title })
						this.apply(response)
						await this.load()
						return true
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de créer ce formulaire.'
						return false
					} finally { this.busy = false }
				},
				async draftFromPublished() {
					if (!this.current?.form) return false
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.post(`/administrator/api/forms/${this.current.form.id}/draft/from-published`, {})
						this.apply(response)
						return true
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de créer le brouillon.'
						return false
					} finally { this.busy = false }
				},
				async saveDraft(content) {
					if (!this.current?.form) return false
					this.busy = true
					this.error = ''
					this.validation = null
					this.preflight = null
					try {
						const response = await application.api.post(
							`/administrator/api/forms/${this.current.form.id}/draft`,
							{ content: JSON.stringify(content) },
						)
						this.apply(response)
						return true
					} catch (error) {
						const data = error.response?.data
						if (data?.validation) {
							this.validation = data.validation
							return false
						}
						this.error = data?.message || error.message || 'Impossible d’enregistrer le brouillon.'
						return false
					} finally { this.busy = false }
				},
				async preview() {
					if (!this.current?.form) return null
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.get(`/administrator/api/forms/${this.current.form.id}/preview`)
						if (!response || typeof response.available !== 'boolean') {
							throw new Error('Le serveur n’a pas renvoyé d’aperçu.')
						}
						return response
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de préparer l’aperçu.'
						return null
					} finally { this.busy = false }
				},
				async runPreflight() {					if (!this.current?.form) return null
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.post(`/administrator/api/forms/${this.current.form.id}/publish/preflight`, {})
						this.preflight = response
						this.validation = response.validation ?? null
						return response
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Le contrôle de publication a échoué.'
						return null
					} finally { this.busy = false }
				},
				async publish(contentHash) {
					if (!this.current?.form) return null
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.post(
							`/administrator/api/forms/${this.current.form.id}/publish`,
							{ contentHash },
						)
						this.apply(response)
						await this.load()
						return response.code ?? null
					} catch (error) {
						const data = error.response?.data
						if (data?.code) {
							this.apply(data)
							return data.code
						}
						this.error = data?.message || error.message || 'La publication a échoué.'
						return null
					} finally { this.busy = false }
				},
				async archive() {
					if (!this.current?.form) return false
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.post(`/administrator/api/forms/${this.current.form.id}/archive`, {})
						this.apply(response)
						await this.load()
						return true
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible d’archiver ce formulaire.'
						return false
					} finally { this.busy = false }
				},
				apply(response) {
					if (!response || !response.form) return
					this.current = {
						form: response.form,
						draft: response.draft ?? null,
						published: response.published ?? null,
					}
					this.validation = response.validation ?? this.validation
				},
				close() {
					this.current = null
					this.validation = null
					this.preflight = null
				},
			},
		})
	},
}
