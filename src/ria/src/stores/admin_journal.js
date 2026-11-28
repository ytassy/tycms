import { defineStore } from 'pinia'

/**
 * Administration du journal d'événements et des livraisons.
 *
 * La permission `SYS_EVENT_READ` est vérifiée par Space côté serveur. L'écran
 * ne propose que les Spaces renvoyés par le contexte et recharge la liste à
 * chaque changement de filtre ou d'onglet.
 */
export const useAdminJournalStore = {
    get(vueApp, application) {
        return defineStore('admin_journal', {
            state: () => ({
                spaces: [],
                definitions: [],
                spaceId: null,
                tab: 'events',
                eventFilters: { type: '', category: '', actorId: '', from: '', to: '', page: 1 },
                deliveryFilters: { channel: '', status: '', from: '', to: '', page: 1 },
                events: { items: [], total: 0, page: 1, pages: 1 },
                deliveries: { items: [], total: 0, page: 1, pages: 1 },
                loading: false,
                error: '',
                detail: null,
            }),
            getters: {
                definitionLabel: (state) => (id) =>
                    state.definitions.find(definition => definition.id === id)?.label ?? id,
            },
            actions: {
                async loadContext() {
                    this.loading = true
                    this.error = ''
                    try {
                        const result = await application.api.get('/administrator/api/journal')
                        this.spaces = result.spaces ?? []
                        this.definitions = result.definitions ?? []

                        if (!this.spaces.some(space => space.id === this.spaceId)) {
                            this.spaceId = this.spaces[0]?.id ?? null
                        }

                        await this.loadTab()
                    } catch (error) {
                        this.error = 'Impossible de charger le journal.'
                    } finally {
                        this.loading = false
                    }
                },
                async setSpace(spaceId) {
                    this.spaceId = spaceId === null || spaceId === '' ? null : Number(spaceId)
                    this.eventFilters.page = 1
                    this.deliveryFilters.page = 1
                    await this.loadTab()
                },
                async setTab(tab) {
                    this.tab = tab === 'deliveries' ? 'deliveries' : 'events'
                    await this.loadTab()
                },
                loadTab() {
                    return this.tab === 'deliveries' ? this.loadDeliveries() : this.loadEvents()
                },
                async loadEvents() {
                    if (this.spaceId === null) return

                    this.loading = true
                    this.error = ''
                    try {
                        const filters = this.eventFilters
                        this.events = await application.api.get('/administrator/api/journal/events', {
                            space_id: this.spaceId,
                            type: filters.type || undefined,
                            category: filters.category || undefined,
                            actor_id: filters.actorId || undefined,
                            from: filters.from || undefined,
                            to: filters.to || undefined,
                            page: filters.page,
                        })
                    } catch (error) {
                        this.error = 'Impossible de charger les événements.'
                    } finally {
                        this.loading = false
                    }
                },
                async loadDeliveries() {
                    if (this.spaceId === null) return

                    this.loading = true
                    this.error = ''
                    try {
                        const filters = this.deliveryFilters
                        this.deliveries = await application.api.get('/administrator/api/journal/deliveries', {
                            space_id: this.spaceId,
                            channel: filters.channel || undefined,
                            status: filters.status || undefined,
                            from: filters.from || undefined,
                            to: filters.to || undefined,
                            page: filters.page,
                        })
                    } catch (error) {
                        this.error = 'Impossible de charger les livraisons.'
                    } finally {
                        this.loading = false
                    }
                },
                applyEventFilters() {
                    this.eventFilters.page = 1
                    return this.loadEvents()
                },
                applyDeliveryFilters() {
                    this.deliveryFilters.page = 1
                    return this.loadDeliveries()
                },
                goEventPage(page) {
                    this.eventFilters.page = Math.max(1, page)
                    return this.loadEvents()
                },
                goDeliveryPage(page) {
                    this.deliveryFilters.page = Math.max(1, page)
                    return this.loadDeliveries()
                },
                async loadEventDetail(id) {
                    this.detail = null
                    this.detail = await application.api.get(`/administrator/api/journal/events/${id}`)
                    return this.detail
                },
                closeDetail() {
                    this.detail = null
                },
            },
        })
    },
}
