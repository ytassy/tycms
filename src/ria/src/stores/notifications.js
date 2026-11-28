import { defineStore } from 'pinia'

const EMPTY_COUNTS = { unseen: 0, unhandled: 0 }

/**
 * Boîte de réception personnelle.
 *
 * Les appels visent `/notifications/api` : le serveur lit le compte dans la
 * session, jamais dans un paramètre. Le panneau garde l'état de lecture et de
 * traitement localement, puis relit les compteurs depuis la réponse.
 */
export const useNotificationStore = {
    get(vueApp, application) {
        return defineStore('notifications', {
            state: () => ({
                items: [],
                counts: { ...EMPTY_COUNTS },
                next: null,
                loading: false,
                loadingMore: false,
                error: '',
            }),
            actions: {
                async load() {
                    this.loading = true
                    this.error = ''
                    try {
                        const result = await application.api.get('/notifications/api')
                        this.items = result.items ?? []
                        this.counts = result.counts ?? { ...EMPTY_COUNTS }
                        this.next = result.next ?? null
                    } catch (error) {
                        this.error = 'Impossible de charger les notifications.'
                    } finally {
                        this.loading = false
                    }
                },
                async loadMore() {
                    if (this.next === null || this.loadingMore) return
                    this.loadingMore = true
                    try {
                        const result = await application.api.get('/notifications/api', {
                            before: this.next.before,
                            beforeId: this.next.id,
                        })
                        this.items.push(...(result.items ?? []))
                        this.counts = result.counts ?? this.counts
                        this.next = result.next ?? null
                    } catch (error) {
                        this.error = 'Impossible de charger la suite de la liste.'
                    } finally {
                        this.loadingMore = false
                    }
                },
                /** Relu régulièrement par le badge, sans charger la liste. */
                async refreshCounts() {
                    try {
                        const result = await application.api.get('/notifications/api/count')
                        this.counts = result.counts ?? this.counts
                    } catch (error) {
                        // Le badge est accessoire : un échec ne doit pas gêner la page.
                    }
                },
                async markSeen(ids) {
                    if (!ids.length) return
                    const result = await application.api.post('/notifications/api/seen', { ids })
                    this.counts = result.counts ?? this.counts
                    const seen = new Set(ids)
                    this.items.forEach(item => {
                        if (seen.has(item.id)) item.seen = true
                    })
                },
                async markHandled(id) {
                    const result = await application.api.post('/notifications/api/handled', { id })
                    this.counts = result.counts ?? this.counts
                    const item = this.items.find(entry => entry.id === id)
                    if (item) {
                        item.handled = true
                        item.seen = true
                    }
                },
                async markAllHandled() {
                    const result = await application.api.post('/notifications/api/handled-all', {})
                    this.counts = result.counts ?? this.counts
                    this.items.forEach(item => {
                        item.handled = true
                        item.seen = true
                    })
                },
            },
        })
    },
}
