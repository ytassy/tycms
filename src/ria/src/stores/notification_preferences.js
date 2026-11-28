import { defineStore } from 'pinia'

const PROVIDER_LABELS = {
    email: 'E-mail',
    telegram: 'Telegram',
    slack: 'Slack',
    discord: 'Discord',
    ntfy: 'ntfy',
    webhook: 'Webhook générique',
}

/**
 * Préférences personnelles de notification.
 *
 * Le serveur renvoie la matrice effective complète : événements, canaux
 * disponibles et valeurs de chaque case. L'écran modifie les valeurs puis les
 * renvoie toutes à l'enregistrement ; le serveur supprime les lignes égales
 * aux défauts.
 */
export const useNotificationPreferencesStore = {
    get(vueApp, application) {
        return defineStore('notification_preferences', {
            state: () => ({
                events: [],
                channels: [],
                preferences: [],
                coreProviders: [],
                extensionProviders: [],
                loading: false,
                saving: false,
                error: '',
            }),
            getters: {
                adjustableChannels: (state) => state.channels.filter(channel => channel.adjustable),
                connections: (state) => state.channels.filter(channel => !channel.global),
                emailChannel: (state) => state.channels.find(channel => channel.provider === 'email') ?? null,
                // Types de connexion proposés par le serveur : Core filtre déjà
                // le webhook générique selon la permission du compte.
                connectionProviders: (state) => state.coreProviders,
                providerLabel: (state) => (provider) => state.coreProviders
                    .find(entry => entry.id === provider)?.label
                    ?? state.extensionProviders.find(entry => entry.id === provider)?.label
                    ?? PROVIDER_LABELS[provider]
                    ?? provider,
            },
            actions: {
                apply(result) {
                    this.events = result.events ?? []
                    this.channels = result.channels ?? []
                    this.coreProviders = result.core_providers ?? []
                    this.extensionProviders = result.extension_providers ?? []

                    // Compléter les cases absentes avec les défauts du serveur :
                    // l'écran peut ainsi lier chaque case à un objet réactif.
                    const stored = new Map((result.preferences ?? []).map(
                        row => [`${row.event_type}|${row.channel}|${row.channel_id}`, row],
                    ))
                    const rows = []

                    for (const event of this.events) {
                        for (const channel of this.channels) {
                            if (!channel.adjustable) continue
                            const key = `${event.id}|${channel.provider}|${channel.id}`
                            rows.push(stored.get(key) ?? {
                                event_type: event.id,
                                channel: channel.provider,
                                channel_id: channel.id,
                                enabled: false,
                                include_self: false,
                                include_others: true,
                            })
                        }
                    }

                    this.preferences = rows
                },
                async load() {
                    this.loading = true
                    this.error = ''
                    try {
                        this.apply(await application.api.get('/notifications/api/preferences'))
                    } catch (error) {
                        this.error = 'Impossible de charger les préférences de notification.'
                    } finally {
                        this.loading = false
                    }
                },
                async savePreferences() {
                    this.saving = true
                    try {
                        // Envoyer une copie propre : le client API transforme les
                        // objets imbriqués et ne doit pas modifier l'état affiché.
                        const rows = this.preferences.map(row => ({
                            event_type: row.event_type,
                            channel: row.channel,
                            channel_id: row.channel_id,
                            enabled: Boolean(row.enabled),
                            include_self: Boolean(row.include_self),
                            include_others: Boolean(row.include_others),
                        }))
                        this.apply(await application.api.post('/notifications/api/preferences/save', { rows }))
                    } finally {
                        this.saving = false
                    }
                },
                async saveConnection(data) {
                    this.saving = true
                    try {
                        this.apply(await application.api.post(
                            '/notifications/api/preferences/connections/save',
                            { data: { ...data } },
                        ))
                    } finally {
                        this.saving = false
                    }
                },
                async deleteConnection(id) {
                    this.saving = true
                    try {
                        this.apply(await application.api.post(
                            '/notifications/api/preferences/connections/delete',
                            { id },
                        ))
                    } finally {
                        this.saving = false
                    }
                },
                testConnection(id) {
                    return application.api.post('/notifications/api/preferences/test', { id })
                },
            },
        })
    },
}
