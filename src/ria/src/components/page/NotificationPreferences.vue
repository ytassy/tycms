<template>
    <div class="notification-preferences">
        <!--
            Les pages publiques n'ont pas la racine App.vue : sans ce montage,
            les messages d'erreur et les confirmations communs ne s'afficheraient
            pas, alors que le client API les déclenche déjà.
        -->
        <AppDialogs />
        <p v-if="!authenticated" class="text-body-secondary">
            Connectez-vous pour gérer vos préférences de notifications.
        </p>

        <template v-else>
            <h3 class="h5">Préférences de notifications</h3>

            <p v-if="loading" role="status">Chargement des préférences de notifications…</p>

            <div v-else-if="error" class="alert alert-warning" role="alert">
                {{ error }}
                <button type="button" class="btn btn-link" @click="load">Réessayer</button>
            </div>

            <template v-else>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h4 class="h5 mb-0">Connexions</h4>
                    <button type="button" class="btn btn-outline-primary" :disabled="saving" @click="openCreate">
                        Ajouter une connexion
                    </button>
                </div>

                <div v-if="emailChannel" class="notification-preferences__connection">
                    <div>
                        <strong>E-mail du compte</strong>
                        <span class="badge text-bg-light ms-1">{{ providerLabel('email') }}</span>
                        <div class="small text-body-secondary">
                            Les messages sont envoyés à l’adresse de votre compte.
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="testingId != null" @click="testConnection(emailChannel)">
                        <span v-if="testingId === emailChannel.id" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                        Tester
                    </button>
                </div>

                <p v-if="!connections.length" class="text-body-secondary">
                    Aucune connexion Telegram, Slack, Discord, ntfy ou webhook.
                </p>

                <div v-for="connection in connections" :key="connection.id" class="notification-preferences__connection">
                    <div>
                        <strong>{{ connection.label }}</strong>
                        <span class="badge text-bg-light ms-1">{{ providerLabel(connection.provider) }}</span>
                        <span v-if="!connection.enabled" class="badge text-bg-secondary ms-1">Désactivée</span>
                        <span v-else-if="connection.last_error_code" class="badge text-bg-warning ms-1">
                            Erreur : {{ connection.last_error_code }}
                        </span>
                        <span v-else-if="connection.verified_at" class="badge text-bg-success ms-1">Vérifiée</span>
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="testingId != null" @click="testConnection(connection)">
                            <span v-if="testingId === connection.id" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                            Tester
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary" :disabled="saving" @click="openEdit(connection)">
                            Modifier
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" :disabled="saving" @click="deleteConnection(connection)">
                            Supprimer
                        </button>
                    </div>
                </div>

                <hr class="my-4">

                <h4 class="h5">Préférences par événement</h4>

                <p class="small text-body-secondary">
                    L’interface est active par défaut ; décochez-la pour les événements que vous ne
                    voulez pas voir dans la cloche. Les canaux externes, email compris, restent
                    désactivés tant que vous ne les activez pas.
                </p>

                <div v-if="!events.length" class="alert alert-info" role="status">
                    Aucun type d’événement notifiable n’est déclaré pour le moment.
                </div>

                <div v-else class="table-responsive">
                    <table class="table table-sm align-middle notification-preferences__matrix">
                        <caption class="visually-hidden">Préférences par événement et par canal</caption>
                        <thead>
                            <tr>
                                <th scope="col">Événement</th>
                                <th v-for="channel in adjustableChannels" :key="channel.id" scope="col">
                                    {{ channel.label }}
                                    <span class="d-block small fw-normal text-body-secondary">
                                        {{ providerLabel(channel.provider) }}
                                        <template v-if="!channel.enabled"> · connexion désactivée</template>
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody v-for="group in eventGroups" :key="group.label">
                            <tr class="notification-preferences__group">
                                <th :colspan="1 + adjustableChannels.length" scope="colgroup">
                                    {{ group.label }}
                                </th>
                            </tr>
                            <tr v-for="event in group.events" :key="event.id">
                                <th scope="row" class="notification-preferences__event">
                                    <span class="d-block">{{ event.label }}</span>
                                    <span class="d-block small fw-normal text-body-secondary">
                                        {{ event.description }}
                                    </span>
                                </th>
                                <td v-for="channel in adjustableChannels" :key="channel.id">
                                    <input_switch
                                        v-model="preference(event, channel).enabled"
                                        :disabled="!channel.enabled || saving"
                                    >
                                        Activer
                                    </input_switch>
                                    <div v-if="preference(event, channel).enabled" class="small mt-1">
                                        <label class="form-check mb-0">
                                            <input
                                                v-model="preference(event, channel).include_self"
                                                type="checkbox"
                                                class="form-check-input"
                                                :disabled="!channel.enabled || saving"
                                            >
                                            Mes actions
                                        </label>
                                        <label class="form-check mb-0">
                                            <input
                                                v-model="preference(event, channel).include_others"
                                                type="checkbox"
                                                class="form-check-input"
                                                :disabled="!channel.enabled || saving"
                                            >
                                            Actions des autres
                                        </label>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <button type="button" class="btn btn-primary" :disabled="saving" @click="savePreferences">
                    Enregistrer les préférences
                </button>
            </template>
        </template>

        <modal :visible="dialogOpen" width="640px" closable @close="closeDialog">
            <template #header>{{ editing ? 'Modifier la connexion' : 'Ajouter une connexion' }}</template>
            <template #body>
                <div v-if="!editing" class="mb-3">
                    <label class="form-label" for="notification-provider">Type de connexion</label>
                    <select id="notification-provider" v-model="form.provider" class="form-select">
                        <option v-for="provider in connectionProviders" :key="provider.id" :value="provider.id">
                            {{ provider.label }}
                        </option>
                        <option v-for="provider in extensionProviders" :key="provider.id" :value="provider.id">
                            {{ provider.label }}
                        </option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="notification-label">Nom</label>
                    <input id="notification-label" v-model="form.label" class="form-control" maxlength="100">
                </div>

                <template v-if="form.provider === 'telegram'">
                    <div class="mb-3">
                        <label class="form-label" for="notification-telegram-mode">Mode</label>
                        <select id="notification-telegram-mode" v-model="form.auth_mode" class="form-select">
                            <option value="site">Bot configuré sur le site</option>
                            <option value="user">Mon propre bot (API Telegram fournie ci-dessous)</option>
                        </select>
                    </div>
                    <div v-if="form.auth_mode === 'user'" class="mb-3">
                        <label class="form-label" for="notification-token">API Telegram du bot</label>
                        <input
                            id="notification-token"
                            v-model="form.token"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            maxlength="512"
                            placeholder="7920000000:AAG4JTS0Lix…"
                        >
                        <div class="form-text">
                            Jeton du bot fourni par BotFather. Laissez vide pour conserver le jeton enregistré.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="notification-chat-id">Chat ID</label>
                        <input
                            id="notification-chat-id"
                            v-model="form.chat_id"
                            class="form-control"
                            maxlength="64"
                            placeholder="00000000000 ou -100…"
                        >
                        <div class="form-text">
                            Identifiant numérique du chat, nom public avec ou sans @, ou lien t.me/nom.
                        </div>
                    </div>
                </template>

                <template v-else-if="form.provider === 'slack' || form.provider === 'discord'">
                    <div class="mb-3">
                        <label class="form-label" for="notification-webhook">Adresse du webhook</label>
                        <input
                            id="notification-webhook"
                            v-model="form.webhook"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            maxlength="512"
                        >
                        <div class="form-text">
                            Seuls les webhooks officiels Slack ou Discord sont acceptés. Laissez vide
                            pour conserver l’adresse enregistrée.
                        </div>
                    </div>
                </template>

                <template v-else-if="form.provider === 'ntfy'">
                    <div class="mb-3">
                        <label class="form-label" for="notification-ntfy-url">Adresse du topic ntfy</label>
                        <input
                            id="notification-ntfy-url"
                            v-model="form.topic_url"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            maxlength="1024"
                            placeholder="https://ntfy.sh/mon-topic"
                        >
                        <div class="form-text">
                            URL complète du topic, sur ntfy.sh ou sur un serveur auto-hébergé.
                            Le topic vaut mot de passe : l’adresse est chiffrée et n’est pas réaffichée.
                            Laissez vide pour conserver l’adresse enregistrée.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="notification-ntfy-token">Jeton d’accès (facultatif)</label>
                        <input
                            id="notification-ntfy-token"
                            v-model="form.token"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            maxlength="512"
                            placeholder="tk_…"
                        >
                        <div class="form-text">
                            À renseigner uniquement si le topic est protégé. Laissez vide pour conserver
                            le jeton enregistré.
                        </div>
                    </div>
                </template>

                <template v-else-if="form.provider === 'webhook'">
                    <div class="mb-3">
                        <label class="form-label" for="notification-webhook-endpoint">URL du webhook</label>
                        <input
                            id="notification-webhook-endpoint"
                            v-model="form.endpoint"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            maxlength="1024"
                            placeholder="https://exemple.test/sms?destinataire=…&text=@@TEXT@@"
                        >
                        <div class="form-text">
                            HTTPS uniquement. Les identifiants présents dans l’URL sont chiffrés et ne sont
                            pas réaffichés ; laissez vide pour conserver l’URL enregistrée.
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="notification-webhook-method">Méthode</label>
                            <select
                                id="notification-webhook-method"
                                v-model="form.method"
                                class="form-select"
                            >
                                <option value="post">POST</option>
                                <option value="get">GET</option>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="notification-webhook-body-type">Corps</label>
                            <select
                                id="notification-webhook-body-type"
                                v-model="form.body_type"
                                class="form-select"
                                :disabled="form.method === 'get'"
                            >
                                <option value="json">JSON</option>
                                <option value="form">Formulaire</option>
                            </select>
                        </div>
                    </div>
                    <div v-if="form.method === 'post'" class="mb-3">
                        <label class="form-label" for="notification-webhook-body">Modèle de corps</label>
                        <textarea
                            id="notification-webhook-body"
                            v-model="form.body"
                            class="form-control font-monospace"
                            rows="4"
                            maxlength="4000"
                            placeholder='{"msg": "@@TEXT@@", "_tel": "+33600000000"}'
                        ></textarea>
                        <div class="form-text">
                            Placeholders : <code>@@TEXT@@</code> (titre et corps), <code>@@TITLE@@</code>,
                            <code>@@BODY@@</code> et <code>@@URL@@</code>. Dans un corps JSON, écrivez le
                            placeholder entre guillemets ; la valeur est échappée automatiquement.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="notification-webhook-authorization">
                            En-tête d’autorisation (facultatif)
                        </label>
                        <input
                            id="notification-webhook-authorization"
                            v-model="form.authorization"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            maxlength="512"
                            placeholder="Bearer …"
                        >
                        <div class="form-text">
                            Envoyé tel quel dans l’en-tête <code>Authorization</code>. Laissez vide pour
                            conserver la valeur enregistrée.
                        </div>
                    </div>
                </template>

                <template v-else>
                    <div v-for="field in providerFields" :key="field.name" class="mb-3">
                        <label class="form-label" :for="`notification-extra-${field.name}`">
                            {{ field.label }}<span v-if="field.required" class="text-danger"> *</span>
                        </label>
                        <select
                            v-if="field.type === 'select'"
                            :id="`notification-extra-${field.name}`"
                            v-model="form.extra[field.name]"
                            class="form-select"
                            :required="field.required"
                        >
                            <option value="">—</option>
                            <option v-for="(optionLabel, optionValue) in field.options" :key="optionValue" :value="optionValue">
                                {{ optionLabel }}
                            </option>
                        </select>
                        <input
                            v-else
                            :id="`notification-extra-${field.name}`"
                            v-model="form.extra[field.name]"
                            :type="field.type === 'secret' ? 'password' : (field.type === 'url' ? 'url' : (field.type === 'number' ? 'number' : 'text'))"
                            class="form-control"
                            :maxlength="field.maxLength"
                            :placeholder="field.placeholder || undefined"
                            :autocomplete="field.type === 'secret' ? 'new-password' : 'off'"
                            :required="field.required"
                        >
                        <div v-if="field.description" class="form-text">{{ field.description }}</div>
                        <div v-if="field.type === 'secret' && editing" class="form-text">
                            Laissez vide pour conserver la valeur enregistrée.
                        </div>
                    </div>
                </template>

                <input_switch v-model="form.enabled">Connexion active</input_switch>
            </template>
            <template #footer>
                <button type="button" class="btn btn-primary ctrl-s" :disabled="saving" @click="saveConnection">
                    Enregistrer
                </button>
                <button type="button" class="btn btn-outline-secondary esc" @click="closeDialog">Fermer</button>
            </template>
        </modal>
    </div>
</template>

<script>
import AppDialogs from '../common/AppDialogs.vue'

const TEST_ERRORS = {
    http_error: 'Le service distant a refusé le message.',
    secret_invalid: 'Le secret enregistré est illisible ; ressaisissez-le.',
    invalid_config: 'La configuration de la connexion est incomplète.',
    invalid_template: 'Le modèle de corps ne produit pas une requête valide.',
    address_refused: 'La destination est une adresse interne ou réservée ; elle est refusée.',
    dns_failed: 'Le nom d’hôte de la destination est introuvable.',
    site_bot_unavailable: 'Le bot Telegram du site n’est pas configuré.',
    smtp_disabled: 'L’envoi d’e-mails est désactivé pour cet espace.',
    user_email_missing: 'Votre compte n’a pas d’adresse e-mail valide.',
    channel_disabled: 'La connexion est désactivée.',
    send_failed: 'L’envoi a échoué.',
}

const EMPTY_FORM = {
    provider: 'telegram',
    label: '',
    enabled: true,
    auth_mode: 'site',
    chat_id: '',
    token: '',
    webhook: '',
    topic_url: '',
    endpoint: '',
    method: 'post',
    body_type: 'json',
    body: '',
    authorization: '',
}

export default {
    components: { AppDialogs },
    props: { authenticated: Boolean },
    data() {
        return {
            dialogOpen: false,
            editing: null,
            form: { ...EMPTY_FORM, extra: {} },
            testingId: null,
        }
    },
    computed: {
        store() { return this.stores.useNotificationPreferencesStore() },
        events() { return this.store.events },
        eventGroups() {
            const groups = []
            const byLabel = new Map()
            for (const event of this.events) {
                const label = (event.ui_group || 'Autres').trim() || 'Autres'
                let group = byLabel.get(label)
                if (!group) {
                    group = { label, events: [] }
                    byLabel.set(label, group)
                    groups.push(group)
                }
                group.events.push(event)
            }
            return groups
        },
        adjustableChannels() { return this.store.adjustableChannels },
        connections() { return this.store.connections },
        emailChannel() { return this.store.emailChannel },
        connectionProviders() { return this.store.connectionProviders },
        extensionProviders() { return this.store.extensionProviders },
        providerFields() {
            return this.extensionProviders.find(provider => provider.id === this.form.provider)?.fields ?? []
        },
        loading() { return this.store.loading },
        saving() { return this.store.saving },
        error() { return this.store.error },
        preferenceMap() {
            const map = {}
            for (const row of this.store.preferences) {
                map[`${row.event_type}|${row.channel}|${row.channel_id}`] = row
            }
            return map
        },
    },
    mounted() {
        if (this.authenticated) this.load()
    },
    methods: {
        load() { return this.store.load() },
        providerLabel(provider) { return this.store.providerLabel(provider) },
        preference(event, channel) {
            // Le store complète toutes les cases : l'objet renvoyé est celui
            // que la sauvegarde enverra, donc la liaison reste réactive.
            return this.preferenceMap[`${event.id}|${channel.provider}|${channel.id}`]
                ?? { enabled: false, include_self: false, include_others: true }
        },
        async savePreferences() {
            this.showModaleWait()
            try {
                await this.store.savePreferences()
            } finally {
                this.hideModaleWait()
            }
            this.showModaleSuccess('Vos préférences de notification sont enregistrées.')
        },
        openCreate() {
            this.editing = null
            this.form = { ...EMPTY_FORM, extra: {} }
            this.dialogOpen = true
        },
        openEdit(connection) {
            this.editing = connection
            const extension = this.extensionProviders.find(provider => provider.id === connection.provider)
            const extra = {}
            for (const field of extension?.fields ?? []) {
                extra[field.name] = field.type === 'secret'
                    ? ''
                    : (connection.config?.[field.name] ?? '')
            }
            this.form = {
                ...EMPTY_FORM,
                provider: connection.provider,
                label: connection.label,
                enabled: Boolean(connection.enabled),
                auth_mode: connection.config?.auth_mode ?? 'site',
                chat_id: connection.config?.chat_id ?? '',
                token: '',
                webhook: '',
                method: connection.config?.method ?? 'post',
                body_type: connection.config?.body_type ?? 'json',
                body: connection.config?.body ?? '',
                extra,
            }
            this.dialogOpen = true
        },
        closeDialog() { if (!this.saving) this.dialogOpen = false },
        async saveConnection() {
            const data = {
                provider: this.form.provider,
                label: this.form.label,
                enabled: Boolean(this.form.enabled),
            }
            if (this.editing) data.id = this.editing.id
            const extension = this.extensionProviders.find(provider => provider.id === this.form.provider)
            if (extension) {
                // Les champs déclarés par le canal sont repris tels quels ; un
                // secret vide conserve la valeur enregistrée côté serveur.
                for (const field of extension.fields) {
                    const value = this.form.extra[field.name]
                    if (field.type === 'secret') {
                        if (value !== undefined && value !== '') data[field.name] = value
                    } else if (value !== undefined) {
                        data[field.name] = value
                    }
                }
            } else if (this.form.provider === 'telegram') {
                data.auth_mode = this.form.auth_mode
                data.chat_id = this.form.chat_id
                if (this.form.token !== '') data.token = this.form.token
            } else if (this.form.provider === 'ntfy') {
                if (this.form.topic_url !== '') data.topic_url = this.form.topic_url
                if (this.form.token !== '') data.token = this.form.token
            } else if (this.form.provider === 'webhook') {
                // Le modèle et la méthode sont visibles à l'édition ; l'URL et
                // l'autorisation restent des secrets jamais réaffichés.
                data.method = this.form.method
                data.body_type = this.form.body_type
                data.body = this.form.body
                if (this.form.endpoint !== '') data.endpoint = this.form.endpoint
                if (this.form.authorization !== '') data.authorization = this.form.authorization
            } else if (this.form.webhook !== '') {
                data.webhook = this.form.webhook
            }

            this.showModaleWait()
            try {
                await this.store.saveConnection(data)
            } finally {
                this.hideModaleWait()
            }
            this.dialogOpen = false
            this.showModaleSuccess('La connexion de notification est enregistrée.')
        },
        async deleteConnection(connection) {
            const confirmed = await this.askYesNoAsync(
                `Supprimer la connexion « ${connection.label} » et ses préférences ?`,
            )
            if (!confirmed) return

            this.showModaleWait()
            try {
                await this.store.deleteConnection(connection.id)
            } finally {
                this.hideModaleWait()
            }
            this.showModaleSuccess('La connexion de notification est supprimée.')
        },
        async testConnection(connection) {
            this.testingId = connection.id
            this.showModaleWait()
            try {
                const result = await this.store.testConnection(connection.id)
                if (result.status === 'sent') {
                    this.showModaleSuccess('Le message de test a été envoyé.')
                } else {
                    this.showModaleWarning(
                        TEST_ERRORS[result.code] ?? `Le test n’a pas abouti (${result.code}).`,
                    )
                }
            } finally {
                this.hideModaleWait()
                this.testingId = null
            }
        },
    },
}
</script>

<style scoped>
.notification-preferences__matrix th:first-child,
.notification-preferences__matrix td:first-child {
    min-width: 14rem;
}

.notification-preferences__group th {
    padding: 1.25rem 0.75rem 0.6rem;
    background-color: var(--bs-tertiary-bg, #f8f9fa);
    box-shadow: none;
    border-top: 1px solid var(--bs-border-color-translucent, #dee2e6);
    border-bottom: 1px solid var(--bs-border-color-translucent, #dee2e6);
    font-weight: 600;
    letter-spacing: 0.01em;
}

.notification-preferences__event {
    font-weight: 600;
}

.notification-preferences__connection {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.75rem 0;
    border-bottom: 1px solid var(--bs-border-color-translucent, #dee2e6);
}

.notification-preferences__connection:last-child {
    border-bottom: 0;
}
</style>
