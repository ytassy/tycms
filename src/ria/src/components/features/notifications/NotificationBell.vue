<template>
    <div ref="root" class="notification-bell">
        <button
            ref="button"
            type="button"
            class="notification-bell__button"
            :aria-expanded="open ? 'true' : 'false'"
            aria-haspopup="dialog"
            :aria-label="bellLabel"
            :title="bellLabel"
            @click="toggle"
        >
            <span class="notification-bell__icon">
                <i :class="icon" aria-hidden="true"></i>
                <span v-if="counts.unseen > 0" class="notification-bell__badge">{{ badge }}</span>
            </span>
        </button>

        <section
            v-if="open"
            ref="panel"
            class="notification-bell__panel"
            role="dialog"
            aria-label="Notifications"
            tabindex="-1"
        >
            <header class="notification-bell__header">
                <strong>Notifications</strong>
                <button
                    type="button"
                    class="btn btn-sm btn-link"
                    :disabled="counts.unhandled === 0 || working"
                    @click="markAllHandled"
                >
                    Tout marquer comme traité
                </button>
            </header>

            <div class="notification-bell__body">
                <p v-if="loading" class="notification-bell__status" role="status">Chargement…</p>
                <p v-else-if="error" class="notification-bell__status text-danger" role="alert">{{ error }}</p>
                <p v-else-if="!items.length" class="notification-bell__status text-body-secondary">
                    Aucune notification.
                </p>

                <ul v-else class="notification-bell__list">
                    <li v-for="item in items" :key="item.id">
                        <a
                            class="notification-bell__item"
                            :class="itemClass(item)"
                            :href="item.url_path || '#'"
                            @click="openItem($event, item)"
                        >
                            <span class="notification-bell__item-head">
                                <span class="notification-bell__item-title">
                                    <span v-if="!item.handled" class="visually-hidden">Non lue : </span>{{ item.title }}
                                </span>
                                <span class="notification-bell__item-side">
                                    <span class="badge text-bg-light notification-bell__space">{{ item.space_title }}</span>
                                    <span
                                        class="notification-bell__state"
                                        :class="{ 'is-visible': !item.handled }"
                                        title="Non lue"
                                        aria-hidden="true"
                                    ></span>
                                </span>
                            </span>
                            <span class="notification-bell__item-body">{{ item.body }}</span>
                            <time class="notification-bell__time" :datetime="item.created_at">
                                {{ formatDate(item.created_at) }}
                            </time>
                        </a>
                    </li>
                </ul>

                <button
                    v-if="next"
                    type="button"
                    class="btn btn-sm btn-outline-secondary notification-bell__more"
                    :disabled="loadingMore"
                    @click="loadMore"
                >
                    {{ loadingMore ? 'Chargement…' : 'Charger plus' }}
                </button>
            </div>

            <footer v-if="preferencesUrl" class="notification-bell__footer">
                <a class="notification-bell__preferences" :href="preferencesUrl">
                    Gérer mes préférences de notification
                </a>
            </footer>
        </section>
    </div>
</template>

<script>
const POLL_INTERVAL_MS = 60000

export default {
    props: {
        icon: { type: String, default: 'fa-solid fa-bell' },
        preferencesUrl: { type: String, default: '' },
    },
    data: () => ({
        open: false,
        working: false,
        timer: null,
    }),
    computed: {
        store() { return this.stores.useNotificationStore() },
        items() { return this.store.items },
        counts() { return this.store.counts },
        next() { return this.store.next },
        loading() { return this.store.loading },
        loadingMore() { return this.store.loadingMore },
        error() { return this.store.error },
        badge() { return this.counts.unseen > 99 ? '99+' : String(this.counts.unseen) },
        bellLabel() {
            return this.counts.unseen > 0
                ? `Notifications, ${this.counts.unseen} non lue(s)`
                : 'Notifications'
        },
    },
    mounted() {
        // Le badge est relu au chargement, au retour sur l'onglet et au focus.
        this.store.refreshCounts()
        this.timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') this.store.refreshCounts()
        }, POLL_INTERVAL_MS)
        document.addEventListener('mousedown', this.onDocumentPointer)
        document.addEventListener('keydown', this.onKeydown)
        document.addEventListener('visibilitychange', this.onVisibilityChange)
        window.addEventListener('focus', this.onFocus)
    },
    beforeUnmount() {
        if (this.timer !== null) window.clearInterval(this.timer)
        document.removeEventListener('mousedown', this.onDocumentPointer)
        document.removeEventListener('keydown', this.onKeydown)
        document.removeEventListener('visibilitychange', this.onVisibilityChange)
        window.removeEventListener('focus', this.onFocus)
    },
    methods: {
        async toggle() {
            if (this.open) {
                this.close()
                return
            }
            await this.openPanel()
        },
        async openPanel() {
            this.open = true
            this.$nextTick(() => this.$refs.panel?.focus())
            await this.store.load()

            // Une liste qui n'a pas pu être relue ne doit pas marquer d'anciennes
            // lignes comme vues.
            if (this.store.error) return

            // Seules les notifications réellement affichées passent à « vu ».
            const unseen = this.items.filter(item => !item.seen).map(item => item.id)
            if (unseen.length > 0) {
                try {
                    await this.store.markSeen(unseen)
                } catch (error) {
                    // Le panneau reste utilisable si le marquage échoue.
                }
            }
        },
        close() {
            this.open = false
            this.$nextTick(() => this.$refs.button?.focus())
        },
        async loadMore() {
            await this.store.loadMore()
            if (this.store.error) return
            const unseen = this.items.filter(item => !item.seen).map(item => item.id)
            if (unseen.length > 0) {
                try {
                    await this.store.markSeen(unseen)
                } catch (error) {
                    // Voir `openPanel`.
                }
            }
        },
        async openItem(event, item) {
            event.preventDefault()

            // Le marquage ne doit pas retarder la navigation ; un échec reste
            // sans conséquence sur l'ouverture de la page cible.
            try {
                await this.store.markHandled(item.id)
            } catch (error) {
                // La notification sera marquée au prochain clic.
            }

            if (item.url_path) window.location.assign(item.url_path)
        },
        async markAllHandled() {
            if (this.working) return
            this.working = true
            try {
                await this.store.markAllHandled()
            } catch (error) {
                // Le message d'erreur est déjà affiché par le client API.
            } finally {
                this.working = false
            }
        },
        itemClass(item) {
            return {
                'is-unread': !item.handled,
                'is-warning': item.severity === 'warning',
                'is-error': item.severity === 'error',
            }
        },
        formatDate(value) {
            const date = new Date(value)
            if (Number.isNaN(date.getTime())) return ''

            return new Intl.DateTimeFormat(undefined, {
                dateStyle: 'short',
                timeStyle: 'short',
            }).format(date)
        },
        onDocumentPointer(event) {
            if (!this.open) return
            if (this.$refs.root?.contains(event.target)) return
            this.open = false
        },
        onKeydown(event) {
            if (event.key === 'Escape' && this.open) {
                event.stopPropagation()
                this.close()
            }
        },
        onVisibilityChange() {
            if (document.visibilityState === 'visible') this.store.refreshCounts()
        },
        onFocus() {
            this.store.refreshCounts()
        },
    },
}
</script>

<style scoped>
.notification-bell {
    position: relative;
    display: flex;
    align-items: stretch;
    height: 100%;
}

.notification-bell__button {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 100%;
    border: 0;
    border-radius: 0;
    background: transparent;
    color: inherit;
    line-height: 1;
    padding: 0.5rem;
    font-size: 1.15rem;
}

.notification-bell__button:hover,
.notification-bell__button:focus-visible {
    background-color: var(--theme-menu-hover-bg, #fff);
    color: var(--theme-menu-hover-color, inherit);
    text-decoration: none;
}

.notification-bell__icon {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}

.notification-bell__badge {
    position: absolute;
    top: -0.45rem;
    right: -0.65rem;
    min-width: 1.1rem;
    padding: 0 0.3rem;
    border-radius: 999px;
    background: var(--bs-danger, #dc3545);
    color: #fff;
    font-size: 0.7rem;
    line-height: 1.1rem;
    text-align: center;
}

.notification-bell__panel {
    position: absolute;
    top: 100%;
    right: 0;
    z-index: 1050;
    display: flex;
    flex-direction: column;
    width: min(380px, calc(100vw - 2rem));
    max-height: min(70vh, 520px);
    overflow: hidden;
    padding: 0.75rem;
    border: 1px solid var(--bs-border-color, #dee2e6);
    border-radius: 0.5rem;
    background: var(--bs-body-bg, #fff);
    box-shadow: 0 0.5rem 1.5rem rgba(0, 0, 0, 0.15);
    text-align: left;
}

/* Sur mobile, le panneau se rattache au header au lieu de la cloche : la
   cloche n'est plus au bord droit, un panneau aligné sur elle déborderait. */
@media (max-width: 991.98px) {
    .notification-bell {
        position: static;
    }

    .notification-bell__panel {
        top: 100%;
        left: 0.75rem;
        right: 0.75rem;
        width: auto;
    }
}

.notification-bell__header {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding-bottom: 0.5rem;
    border-bottom: 1px solid var(--bs-border-color, #dee2e6);
}

/* Seule la liste défile : l’en-tête et le lien de pied restent visibles. */
.notification-bell__body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
}

.notification-bell__status {
    margin: 0.75rem 0;
}

.notification-bell__list {
    list-style: none;
    margin: 0;
    padding: 0;
}

.notification-bell__item {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    padding: 0.6rem 0.5rem;
    border-bottom: 1px solid var(--bs-border-color-translucent, rgba(0, 0, 0, 0.08));
    border-left: 3px solid transparent;
    color: inherit;
    text-decoration: none;
}

.notification-bell__item:hover,
.notification-bell__item:focus-visible {
    background: var(--bs-tertiary-bg, #f8f9fa);
}

.notification-bell__item.is-unread {
    /* Voile neutre très léger, sans teinte de la couleur principale. */
    background: rgba(var(--bs-body-color-rgb, 33, 37, 41), 0.03);
}

.notification-bell__item.is-unread .notification-bell__item-title {
    font-weight: 700;
}

.notification-bell__item-side {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    flex: 0 0 auto;
}

/* Puce des notifications non lues. La largeur reste réservée pour que le
   badge de Space ne se décale pas quand la notification est marquée lue. */
.notification-bell__state {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 0.9rem;
    height: 0.9rem;
    flex: 0 0 auto;
}

.notification-bell__state.is-visible::before {
    content: "";
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 50%;
    background: var(--bs-primary, #0d6efd);
    box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb, 13, 110, 253), 0.15);
}

.notification-bell__item.is-warning {
    border-left-color: var(--bs-warning, #ffc107);
}

.notification-bell__item.is-error {
    border-left-color: var(--bs-danger, #dc3545);
}

.notification-bell__item-head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.5rem;
}

.notification-bell__item-title {
    font-weight: 600;
}

.notification-bell__space {
    flex: 0 0 auto;
    font-size: 0.7rem;
    font-weight: 400;
}

.notification-bell__item-body {
    font-size: 0.875rem;
    color: var(--bs-secondary-color, #6c757d);
}

.notification-bell__time {
    font-size: 0.75rem;
    color: var(--bs-secondary-color, #6c757d);
}

.notification-bell__more {
    width: 100%;
    margin-top: 0.5rem;
}

/* Le lien reste fixe sous la zone défilante, sans recouvrir la dernière ligne. */
.notification-bell__footer {
    flex: 0 0 auto;
    margin-top: 0.75rem;
    padding-top: 0.5rem;
    border-top: 1px solid var(--bs-border-color, #dee2e6);
}

.notification-bell__preferences {
    font-size: 0.875rem;
}
</style>
