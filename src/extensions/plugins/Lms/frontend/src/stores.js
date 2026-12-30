import { defineStore } from 'pinia'

export const useAdminLmsStore = {
	get(vueApp, application) {
		return defineStore('admin_lms', {
			state: () => ({
				spaceId: null,
				spaceTitle: '',
				canEdit: false,
				locales: [],
				categories: [],
				courses: [],
				topics: [],
				lessons: [],
				publicationSpaces: [],
				roles: [],
				canManageOrders: false,
				menuItems: [],
				acceptances: [],
				loading: false,
				busy: false,
				error: '',
			}),
			actions: {
				async load() {
					this.loading = true
					this.error = ''
					try {
						const response = await application.api.get('/administrator/api/lms/directory')
						if (!response || !Array.isArray(response.categories) || !Array.isArray(response.courses)
							|| !Array.isArray(response.topics) || !Array.isArray(response.lessons)
							|| !Array.isArray(response.publicationSpaces) || !Array.isArray(response.menuItems)
							|| !Array.isArray(response.locales) || !Array.isArray(response.roles)) {
							throw new Error('Réponse invalide du serveur : le catalogue LMS n’a pas pu être vérifié.')
						}
						this.spaceId = Number.isInteger(response.spaceId) ? response.spaceId : null
						this.spaceTitle = typeof response.spaceTitle === 'string' ? response.spaceTitle : ''
						this.canEdit = response.canEdit === true
						this.canManageOrders = response.canManageOrders === true
						this.locales = response.locales
						this.categories = response.categories
						this.courses = response.courses
						this.topics = response.topics
						this.lessons = response.lessons
						this.publicationSpaces = response.publicationSpaces
						this.roles = response.roles
						this.menuItems = response.menuItems
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de charger le catalogue LMS.'
					} finally {
						this.loading = false
					}
				},
				async loadAcceptances() {
					this.loading = true
					this.error = ''
					try {
						const response = await application.api.get('/administrator/api/lms/acceptances')
						if (typeof response?.message === 'string' && response.message !== '' && !Array.isArray(response?.items)) {
							// Refus d'ACL : afficher le message du serveur.
							throw new Error(response.message)
						}
						if (!Array.isArray(response?.items)) throw new Error('Réponse invalide du serveur : les validations préalables n’ont pas pu être vérifiées.')
						this.acceptances = response.items
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de charger les validations préalables.'
					} finally {
						this.loading = false
					}
				},
				async saveCategory(payload) {
					return this.mutate('/administrator/api/lms/categories/save', { data: payload }, 'La catégorie n’a pas pu être enregistrée.')
				},
				async deleteCategory(id) {
					return this.mutate('/administrator/api/lms/categories/delete', { id }, 'La catégorie n’a pas pu être supprimée.')
				},
				async purgeCategory(id) {
					return this.mutate('/administrator/api/lms/categories/purge', { id }, 'La catégorie n’a pas pu être supprimée définitivement.')
				},
				async saveCourse(payload) {
					return this.mutate('/administrator/api/lms/courses/save', { data: payload }, 'Le cours n’a pas pu être enregistré.')
				},
				async deleteCourse(id) {
					return this.mutate('/administrator/api/lms/courses/delete', { id }, 'Le cours n’a pas pu être supprimé.')
				},
				async purgeCourse(id) {
					return this.mutate('/administrator/api/lms/courses/purge', { id }, 'Le cours n’a pas pu être supprimé définitivement.')
				},
				async saveTopic(payload) {
					return this.mutate('/administrator/api/lms/topics/save', { data: payload }, 'Le topic n’a pas pu être enregistré.')
				},
				async deleteTopic(id) {
					return this.mutate('/administrator/api/lms/topics/delete', { id }, 'Le topic n’a pas pu être supprimé.')
				},
				async purgeTopic(id) {
					return this.mutate('/administrator/api/lms/topics/purge', { id }, 'Le topic n’a pas pu être supprimé définitivement.')
				},
				async readLesson(id) {
					try {
						const response = await application.api.get('/administrator/api/lms/lessons/read', { id })
						if (!response || !Number.isInteger(response.id)) throw new Error('Leçon introuvable.')
						return response
					} catch (error) {
						this.error = error.response?.data?.message || error.message || 'Impossible de charger la leçon.'
						return null
					}
				},
				async saveLesson(payload) {
					return this.mutate('/administrator/api/lms/lessons/save', { data: payload }, 'La leçon n’a pas pu être enregistrée.')
				},
				async deleteLesson(id) {
					return this.mutate('/administrator/api/lms/lessons/delete', { id }, 'La leçon n’a pas pu être supprimée.')
				},
				async purgeLesson(id) {
					return this.mutate('/administrator/api/lms/lessons/purge', { id }, 'La leçon n’a pas pu être supprimée définitivement.')
				},
				async mutate(url, payload, fallback) {
					if (this.busy) return false
					this.busy = true
					this.error = ''
					try {
						const response = await application.api.post(url, payload)
						if (!response || response.deleted !== true && !Number.isInteger(response.id)) {
							throw new Error('Le serveur n’a pas confirmé la modification du catalogue.')
						}
						await this.load()
						if (this.error) return false
						return response.deleted === true ? true : response.id
					} catch (error) {
						this.error = error.response?.data?.message || error.message || fallback
						return false
					} finally {
						this.busy = false
					}
				},
			},
		})
	},
}
