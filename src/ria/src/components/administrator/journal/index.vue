<template>
    <section>
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
                <p class="text-muted mb-0">
                    Événements métier, notifications et journaux techniques.
                </p>
            </div>
            <div class="col-auto">
                <label class="form-label" for="journal-space">Espace</label>
                <select id="journal-space" v-model="store.spaceId" class="form-select form-select-sm" @change="changeSpace">
                    <option v-for="space in store.spaces" :key="space.id" :value="space.id">{{ space.title }}</option>
                </select>
            </div>
        </div>

        <div v-if="store.error" class="alert alert-warning" role="alert">{{ store.error }}</div>

        <div v-if="!store.spaces.length && !store.loading" class="alert alert-info" role="status">
            Aucun espace ne vous autorise à consulter le journal.
        </div>

        <template v-else>
            <tabs v-model="activeTab">
                <tab label="Événements">
                <form class="row g-2 align-items-end mb-3" @submit.prevent="applyEvents">
                    <div class="col-auto">
                        <label class="form-label" for="journal-event-type">Type</label>
                        <select id="journal-event-type" v-model="store.eventFilters.type" class="form-select form-select-sm">
                            <option value="">Tous</option>
                            <option v-for="definition in store.definitions" :key="definition.id" :value="definition.id">
                                {{ definition.label }}
                            </option>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label" for="journal-event-category">Catégorie</label>
                        <select id="journal-event-category" v-model="store.eventFilters.category" class="form-select form-select-sm">
                            <option value="">Toutes</option>
                            <option value="user">Utilisateur</option>
                            <option value="technical">Technique</option>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label" for="journal-event-actor">Acteur</label>
                        <input id="journal-event-actor" v-model="store.eventFilters.actorId" type="number" min="1" step="1" class="form-control form-control-sm" style="width: 7rem;">
                    </div>
                    <div class="col-auto">
                        <label class="form-label" for="journal-event-from">Du</label>
                        <input id="journal-event-from" v-model="store.eventFilters.from" type="date" class="form-control form-control-sm">
                    </div>
                    <div class="col-auto">
                        <label class="form-label" for="journal-event-to">Au</label>
                        <input id="journal-event-to" v-model="store.eventFilters.to" type="date" class="form-control form-control-sm">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
                    </div>
                </form>

                <spinner v-if="store.loading" />
                <div v-else class="card shadow-sm border-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Texte</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Catégorie</th>
                                    <th scope="col">Sévérité</th>
                                    <th scope="col">Acteur</th>
                                    <th scope="col">Objet</th>
                                    <th scope="col" class="text-end">Détail</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="event in store.events.items" :key="event.id">
                                    <td class="small text-nowrap">{{ event.created_at }}</td>
                                    <td>
                                        <pre class="small mb-0 journal-raw-body">{{ event.body || '—' }}</pre>
                                    </td>
                                    <td>
                                        <span class="d-block">{{ store.definitionLabel(event.event_type) }}</span>
                                        <code class="small text-muted">{{ event.event_type }}</code>
                                    </td>
                                    <td>{{ event.category }}</td>
                                    <td><span class="badge" :class="severityClass(event.severity)">{{ event.severity }}</span></td>
                                    <td class="small">
                                        {{ event.actor_id ?? '—' }}
                                        <span class="text-muted">({{ event.actor_type }})</span>
                                    </td>
                                    <td class="small">
                                        {{ event.subject_type ?? '—' }}<span v-if="event.subject_id"> #{{ event.subject_id }}</span>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="openDetail(event.id)">
                                            Voir
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="store.events.items.length === 0">
                                    <td colspan="8" class="text-center text-muted py-4">Aucun événement pour ces filtres.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <nav v-if="store.events.pages > 1" class="mt-3" aria-label="Pagination des événements">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item" :class="{ disabled: store.events.page <= 1 }">
                            <button type="button" class="page-link" @click="goEventPage(store.events.page - 1)">Précédent</button>
                        </li>
                        <li class="page-item disabled">
                            <span class="page-link">Page {{ store.events.page }} / {{ store.events.pages }} ({{ store.events.total }})</span>
                        </li>
                        <li class="page-item" :class="{ disabled: store.events.page >= store.events.pages }">
                            <button type="button" class="page-link" @click="goEventPage(store.events.page + 1)">Suivant</button>
                        </li>
                    </ul>
                </nav>

                <details class="mt-4">
                    <summary class="h6">Catalogue des définitions ({{ store.definitions.length }})</summary>
                    <div class="table-responsive mt-2">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Identifiant</th>
                                    <th scope="col">Libellé</th>
                                    <th scope="col">Catégorie</th>
                                    <th scope="col">Sévérité</th>
                                    <th scope="col">Notifiable</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="definition in store.definitions" :key="definition.id">
                                    <td><code>{{ definition.id }}</code></td>
                                    <td>
                                        {{ definition.label }}
                                        <div class="small text-muted">{{ definition.description }}</div>
                                    </td>
                                    <td>{{ definition.category }}</td>
                                    <td>{{ definition.severity }}</td>
                                    <td>{{ definition.notifiable ? 'Oui' : 'Non' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </details>
                </tab>

                <tab label="Notifications">
                <form class="row g-2 align-items-end mb-3" @submit.prevent="applyDeliveries">
                    <div class="col-auto">
                        <label class="form-label" for="journal-delivery-channel">Canal</label>
                        <input id="journal-delivery-channel" v-model="store.deliveryFilters.channel" class="form-control form-control-sm" style="width: 9rem;" placeholder="telegram">
                    </div>
                    <div class="col-auto">
                        <label class="form-label" for="journal-delivery-status">Statut</label>
                        <select id="journal-delivery-status" v-model="store.deliveryFilters.status" class="form-select form-select-sm">
                            <option value="">Tous</option>
                            <option value="pending">pending</option>
                            <option value="processing">processing</option>
                            <option value="sent">sent</option>
                            <option value="failed">failed</option>
                            <option value="skipped">skipped</option>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label" for="journal-delivery-from">Du</label>
                        <input id="journal-delivery-from" v-model="store.deliveryFilters.from" type="date" class="form-control form-control-sm">
                    </div>
                    <div class="col-auto">
                        <label class="form-label" for="journal-delivery-to">Au</label>
                        <input id="journal-delivery-to" v-model="store.deliveryFilters.to" type="date" class="form-control form-control-sm">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
                    </div>
                </form>

                <spinner v-if="store.loading" />
                <div v-else class="card shadow-sm border-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Notification</th>
                                    <th scope="col">Message envoyé</th>
                                    <th scope="col">Canal</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Essais</th>
                                    <th scope="col">Code / HTTP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="delivery in store.deliveries.items" :key="delivery.id">
                                    <td class="small text-nowrap">{{ delivery.created_at }}</td>
                                    <td>
                                        <span class="d-block">{{ delivery.title }}</span>
                                        <code class="small text-muted">#{{ delivery.notification_id }} · {{ delivery.event_type }}</code>
                                    </td>
                                    <td>
                                        <pre class="small mb-0 journal-raw-body">{{ delivery.body || '—' }}</pre>
                                    </td>
                                    <td>
                                        <span class="d-block">{{ delivery.channel }}</span>
                                        <span class="small text-muted">connexion {{ delivery.channel_id }}</span>
                                    </td>
                                    <td><span class="badge" :class="deliveryStatusClass(delivery.status)">{{ delivery.status }}</span></td>
                                    <td>{{ delivery.attempts }}</td>
                                    <td class="small">
                                        <code v-if="delivery.data?.code">{{ delivery.data.code }}</code>
                                        <span v-if="delivery.data?.http_status" class="ms-1">HTTP {{ delivery.data.http_status }}</span>
                                        <span v-if="!delivery.data?.code" class="text-muted">—</span>
                                    </td>
                                </tr>
                                <tr v-if="store.deliveries.items.length === 0">
                                    <td colspan="7" class="text-center text-muted py-4">Aucune livraison pour ces filtres.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <nav v-if="store.deliveries.pages > 1" class="mt-3" aria-label="Pagination des livraisons">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item" :class="{ disabled: store.deliveries.page <= 1 }">
                            <button type="button" class="page-link" @click="goDeliveryPage(store.deliveries.page - 1)">Précédent</button>
                        </li>
                        <li class="page-item disabled">
                            <span class="page-link">Page {{ store.deliveries.page }} / {{ store.deliveries.pages }} ({{ store.deliveries.total }})</span>
                        </li>
                        <li class="page-item" :class="{ disabled: store.deliveries.page >= store.deliveries.pages }">
                            <button type="button" class="page-link" @click="goDeliveryPage(store.deliveries.page + 1)">Suivant</button>
                        </li>
                    </ul>
                </nav>
                </tab>
                <tab label="Technique">
                    <template #default="{ active }">
                        <logs :active="active" />
                    </template>
                </tab>
            </tabs>
        </template>

        <modal :visible="store.detail !== null" width="900px" closable @close="store.closeDetail()">
            <template #header>Événement #{{ store.detail?.id }}</template>
            <template #body>
                <div v-if="store.detail">
                    <dl class="row small mb-3">
                        <dt class="col-sm-3">Type</dt>
                        <dd class="col-sm-9"><code>{{ store.detail.event_type }}</code></dd>
                        <dt class="col-sm-3">Date</dt>
                        <dd class="col-sm-9">{{ store.detail.created_at }}</dd>
                        <dt class="col-sm-3">Acteur</dt>
                        <dd class="col-sm-9">{{ store.detail.actor_id ?? '—' }} ({{ store.detail.actor_type }})</dd>
                        <dt class="col-sm-3">Objet</dt>
                        <dd class="col-sm-9">
                            {{ store.detail.subject_type ?? '—' }}
                            <span v-if="store.detail.subject_id">#{{ store.detail.subject_id }}</span>
                        </dd>
                    </dl>
                    <h3 class="h6">Charge utile</h3>
                    <pre class="bg-light rounded p-2 small text-wrap mb-0">{{ JSON.stringify(store.detail.data, null, 2) }}</pre>
                </div>
            </template>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary esc" @click="store.closeDetail()">Fermer</button>
            </template>
        </modal>
    </section>
</template>

<script>
import logs from '../logs/index.vue'

export default {
    components: { logs },
    data() {
        return { technicalTab: false }
    },
    computed: {
        store() { return this.stores.useAdminJournalStore() },
        activeTab: {
            get() {
                if (this.technicalTab) return 2
                return this.store.tab === 'deliveries' ? 1 : 0
            },
            set(index) {
                this.technicalTab = index === 2
                if (index < 2) this.store.setTab(index === 1 ? 'deliveries' : 'events')
            },
        },
    },
    mounted() {
        this.store.loadContext()
    },
    methods: {
        changeSpace() { return this.store.setSpace(this.store.spaceId) },
        applyEvents() { return this.store.applyEventFilters() },
        applyDeliveries() { return this.store.applyDeliveryFilters() },
        goEventPage(page) { return this.store.goEventPage(page) },
        goDeliveryPage(page) { return this.store.goDeliveryPage(page) },
        openDetail(id) { return this.store.loadEventDetail(id) },
        severityClass(severity) {
            return severity === 'error' ? 'text-bg-danger' : (severity === 'warning' ? 'text-bg-warning' : 'text-bg-secondary')
        },
        deliveryStatusClass(status) {
            return {
                pending: 'text-bg-secondary',
                processing: 'text-bg-info',
                sent: 'text-bg-success',
                failed: 'text-bg-danger',
                skipped: 'text-bg-light',
            }[status] ?? 'text-bg-secondary'
        },
    },
}
</script>

<style scoped>
.journal-raw-body {
    max-height: 7rem;
    max-width: 28rem;
    overflow: auto;
    white-space: pre-wrap;
    word-break: break-word;
    font-size: 0.75rem;
}
</style>
