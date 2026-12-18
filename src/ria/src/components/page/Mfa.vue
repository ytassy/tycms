<template>
    <div class="mfa-settings">
        <p v-if="!authenticated" class="text-body-secondary">
            Connectez-vous pour gérer votre double authentification.
        </p>

        <template v-else>
            <p v-if="loading" role="status">Chargement de la double authentification…</p>
            <div v-else-if="loadError" class="alert alert-warning" role="alert">
                {{ loadError }} <button type="button" class="btn btn-link" @click="load">Réessayer</button>
            </div>

            <template v-else-if="state">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <h3 class="h5 mb-0">Double authentification</h3>
                    <span :class="['badge', hasFactors ? 'text-bg-success' : 'text-bg-secondary']">
                        {{ hasFactors ? 'Activée' : 'Inactive' }}
                    </span>
                </div>

                <p v-if="state.required && !hasFactors" class="alert alert-warning" role="alert">
                    Votre espace principal impose la double authentification. Activez un moyen dès maintenant.
                </p>
                <p v-if="!state.email_verified" class="alert alert-warning" role="alert">
                    Votre adresse e-mail n’est pas encore validée.
                </p>
                <div v-if="state.email_change_pending" class="alert alert-info" role="status">
                    Changement d’adresse en attente vers <strong>{{ state.email_change_pending.new_email }}</strong>.
                    <button type="button" class="btn btn-link btn-sm" @click="cancelEmailChange">Annuler</button>
                </div>

                <p class="small text-body-secondary">
                    Compte : {{ state.email }}. Les moyens autorisés par votre espace sont :
                    {{ state.methods.map(methodLabel).join(', ') || 'aucun' }}.
                </p>
                <p v-if="!visibleSectionCount" class="alert alert-info" role="status">
                    Aucun moyen MFA n’est disponible pour cet espace. Contactez un administrateur
                    pour activer le transport ou autoriser un moyen.
                </p>

                <section v-if="settings.show_totp && (canAdd('totp') || factorsOf('totp').length)" class="border-top pt-3 mt-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h4 class="h6 mb-0">Applications d’authentification</h4>
                        <button v-if="!settings.readonly && canAdd('totp')" type="button" class="btn btn-sm btn-outline-primary" @click="openAdd('totp')">
                            Ajouter
                        </button>
                    </div>
                    <p v-if="!factorsOf('totp').length" class="small text-body-secondary mt-2 mb-0">Aucune application configurée.</p>
                    <ul v-else class="list-group list-group-flush mt-2">
                        <li v-for="factor in factorsOf('totp')" :key="factor.id" class="list-group-item d-flex flex-wrap gap-2 align-items-center px-0">
                            <span class="flex-grow-1">
                                {{ factor.label }}
                                <span v-if="!factor.usable" class="badge text-bg-secondary ms-1">Désactivé par l’espace</span>
                            </span>
                            <span class="small text-body-secondary">{{ factor.last_used_at ? `Utilisé le ${$date(factor.last_used_at, 'DD/MM/YYYY HH:mm')}` : 'Jamais utilisé' }}</span>
                            <button v-if="!settings.readonly && factor.removable" type="button" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="removeFactor(factor)">
                                Supprimer
                            </button>
                        </li>
                    </ul>
                </section>

                <section v-if="settings.show_sms && (canAdd('sms') || factorsOf('sms').length)" class="border-top pt-3 mt-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h4 class="h6 mb-0">Numéros SMS</h4>
                        <button v-if="!settings.readonly && canAdd('sms')" type="button" class="btn btn-sm btn-outline-primary" @click="openAdd('sms')">
                            Ajouter
                        </button>
                    </div>
                    <p v-if="!factorsOf('sms').length" class="small text-body-secondary mt-2 mb-0">Aucun numéro configuré.</p>
                    <ul v-else class="list-group list-group-flush mt-2">
                        <li v-for="factor in factorsOf('sms')" :key="factor.id" class="list-group-item d-flex flex-wrap gap-2 align-items-center px-0">
                            <span class="flex-grow-1">
                                {{ factor.label }} <span class="small text-body-secondary">{{ factor.destination }}</span>
                                <span v-if="!factor.usable" class="badge text-bg-secondary ms-1">Transport indisponible</span>
                            </span>
                            <button v-if="!settings.readonly && factor.removable" type="button" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="removeFactor(factor)">
                                Supprimer
                            </button>
                        </li>
                    </ul>
                </section>

                <section v-if="settings.show_email && (canAdd('email') || factorsOf('email').length)" class="border-top pt-3 mt-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h4 class="h6 mb-0">Code par e-mail</h4>
                        <button v-if="!settings.readonly && canAdd('email') && !factorsOf('email').length" type="button" class="btn btn-sm btn-outline-primary" @click="openAdd('email')">
                            Activer
                        </button>
                    </div>
                    <p v-if="!factorsOf('email').length" class="small text-body-secondary mt-2 mb-0">Aucun code par e-mail activé.</p>
                    <ul v-else class="list-group list-group-flush mt-2">
                        <li v-for="factor in factorsOf('email')" :key="factor.id" class="list-group-item d-flex flex-wrap gap-2 align-items-center px-0">
                            <span class="flex-grow-1">{{ factor.destination }} <span v-if="!factor.usable" class="badge text-bg-secondary ms-1">Transport indisponible</span></span>
                            <button v-if="!settings.readonly && factor.removable" type="button" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="removeFactor(factor)">
                                Désactiver
                            </button>
                        </li>
                    </ul>
                </section>

                <section v-if="settings.show_telegram && (canAdd('telegram') || factorsOf('telegram').length)" class="border-top pt-3 mt-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h4 class="h6 mb-0">Telegram</h4>
                        <button v-if="!settings.readonly && canAdd('telegram') && !factorsOf('telegram').length" type="button" class="btn btn-sm btn-outline-primary" @click="openAdd('telegram')">
                            Ajouter
                        </button>
                    </div>
                    <p v-if="!factorsOf('telegram').length" class="small text-body-secondary mt-2 mb-0">Aucun chat Telegram associé.</p>
                    <ul v-else class="list-group list-group-flush mt-2">
                        <li v-for="factor in factorsOf('telegram')" :key="factor.id" class="list-group-item d-flex flex-wrap gap-2 align-items-center px-0">
                            <span class="flex-grow-1">
                                {{ factor.label }} <span class="small text-body-secondary">{{ factor.destination }}</span>
                                <span v-if="!factor.usable" class="badge text-bg-secondary ms-1">Bot indisponible</span>
                            </span>
                            <button v-if="!settings.readonly && factor.removable" type="button" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="removeFactor(factor)">
                                Retirer
                            </button>
                        </li>
                    </ul>
                </section>

                <section v-if="settings.show_backup_codes && hasFactors" class="border-top pt-3 mt-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h4 class="h6 mb-0">Codes de secours</h4>
                        <button v-if="!settings.readonly && hasFactors" type="button" class="btn btn-sm btn-outline-primary" :disabled="busy" @click="generateCodes">
                            Générer de nouveaux codes
                        </button>
                    </div>
                    <p class="small text-body-secondary mt-2 mb-0">
                        {{ state.backup_codes_remaining }} code(s) de secours restant(s).
                        Conservez-les hors ligne, jamais à côté de votre mot de passe.
                    </p>
                </section>
            </template>
        </template>

        <ReauthDialog :visible="reauthOpen" :status="reauthStatus" @close="closeReauth" @done="finishReauth" />

        <modal :visible="setup.open" width="560px" :closable="!busy" @close="closeSetup">
            <template #header>{{ setupTitle }}</template>
            <template #body>
                <div v-if="setup.error" class="alert alert-warning" role="alert">{{ setup.error }}</div>

                <div v-if="setup.step === 'start'">
                    <div v-if="setup.method === 'sms'" class="mb-3">
                        <label class="form-label" for="mfa-add-phone">Numéro de téléphone</label>
                        <input id="mfa-add-phone" v-model="setup.phone" class="form-control"
                            inputmode="tel" placeholder="+33612345678" :disabled="busy">
                    </div>
                    <p v-else-if="setup.method === 'email'" class="small text-body-secondary">
                        Le code sera envoyé à l’adresse de votre compte.
                    </p>
                    <p v-else-if="setup.method === 'telegram'" class="small text-body-secondary">
                        Le lien direct et la commande manuelle seront affichés à l’étape suivante.
                    </p>
                    <div class="mb-3">
                        <label class="form-label" for="mfa-add-label">Nom du moyen (facultatif)</label>
                        <input id="mfa-add-label" v-model="setup.label" class="form-control" maxlength="100" :disabled="busy">
                    </div>
                    <button type="button" class="btn btn-primary ctrl-s" :disabled="busy || (setup.method === 'sms' && !setup.phone)"
                        @click="startSetup">
                        {{ setupStartText }}
                    </button>
                </div>

                <div v-else-if="setup.step === 'confirm'">
                    <template v-if="isSetupTelegram">
                        <TelegramLink v-if="setup.link && setup.command" :link="setup.link" :command="setup.command"
                            :bot-username="setup.botUsername ?? ''" />
                        <div class="mt-3">
                            <p v-if="setup.telegramStatus === 'waiting' || setup.telegramStatus === 'idle'" class="small text-body-secondary mb-2" role="status">
                                En attente de l’ouverture du lien dans Telegram…
                            </p>
                            <template v-else-if="setup.telegramStatus === 'proposed' && setup.telegramChat">
                                <p class="mb-1">
                                    Chat proposé :
                                    <strong>{{ setup.telegramChat.name }}</strong>
                                    <span v-if="setup.telegramChat.username"> (@{{ setup.telegramChat.username }})</span>
                                </p>
                                <p class="small text-body-secondary">
                                    Vérifiez qu’il s’agit bien de votre compte Telegram, puis confirmez l’association.
                                </p>
                                <button type="button" class="btn btn-primary ctrl-s" :disabled="busy" @click="confirmSetup">
                                    Confirmer l’association
                                </button>
                            </template>
                            <template v-else-if="setup.telegramStatus === 'expired'">
                                <p class="alert alert-warning py-2 small" role="alert">
                                    Ce lien d’association a expiré.
                                </p>
                                <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="startSetup">
                                    Recevoir un nouveau lien
                                </button>
                            </template>
                        </div>
                    </template>

                    <template v-else>
                        <div v-if="setup.method === 'totp'" class="my-3">
                            <MfaAppLinks />
                            <div class="text-center">
                                <QrCode v-if="setup.uri" :value="setup.uri" />
                                <p class="small text-body-secondary mt-2 mb-1">Scannez ce QR code avec votre application, puis saisissez le code généré.</p>
                                <p v-if="setup.secret" class="small mb-0">Ou saisissez le secret : <code>{{ setup.secret }}</code></p>
                            </div>
                        </div>
                        <p v-if="setup.destination" class="small text-body-secondary">Code envoyé à {{ setup.destination }}.</p>
                        <div class="mb-3">
                            <label class="form-label" for="mfa-confirm-label">Nom du moyen (facultatif)</label>
                            <input id="mfa-confirm-label" v-model="setup.label" class="form-control"
                                maxlength="100" :disabled="busy" placeholder="Par exemple : téléphone de secours">
                        </div>
                        <label class="form-label" for="mfa-add-code">Code de vérification</label>
                        <input id="mfa-add-code" v-model="setup.code" class="form-control form-control-lg" inputmode="numeric"
                            autocomplete="one-time-code" maxlength="6" autofocus :disabled="busy" @keyup.enter="confirmSetup">
                        <button type="button" class="btn btn-primary ctrl-s mt-3" :disabled="busy || setup.code.length < 6" @click="confirmSetup">
                            Activer ce moyen
                        </button>
                    </template>
                </div>
            </template>
        </modal>

        <modal :visible="codesOpen" width="560px" :closable="false" @close="closeCodes">
            <template #header>Codes de secours</template>
            <template #body>
                <p class="small text-body-secondary">
                    Ces codes ne seront plus affichés. Imprimez-les ou conservez-les dans un endroit sûr, et ne les rangez pas à côté de votre mot de passe.
                </p>
                <ul class="list-unstyled font-monospace">
                    <li v-for="item in generatedCodes" :key="item">{{ item }}</li>
                </ul>
                <div class="d-flex gap-2 mb-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="copyCodes">Copier</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="downloadCodes">Télécharger</button>
                </div>
                <label class="form-check">
                    <input v-model="codesAck" type="checkbox" class="form-check-input">
                    J’ai bien récupéré mes codes
                </label>
            </template>
            <template #footer>
                <button type="button" class="btn btn-primary" :disabled="!codesAck" @click="closeCodes">J’ai terminé</button>
            </template>
        </modal>
    </div>
</template>

<script>
import ReauthDialog from '../features/mfa/ReauthDialog.vue'
import QrCode from '../features/mfa/QrCode.vue'
import MfaAppLinks from '../features/mfa/MfaAppLinks.vue'
import TelegramLink from '../features/mfa/TelegramLink.vue'

export default {
    components: { ReauthDialog, QrCode, MfaAppLinks, TelegramLink },
    props: {
        authenticated: Boolean,
        settings: { type: Object, required: true },
    },
    data() {
        return {
            loading: true, loadError: '', busy: false, state: null,
            reauthOpen: false, reauthStatus: { recent: false, methods: [], factors: [], sso_providers: [] }, reauthResolve: null,
            setup: {
                open: false, method: 'totp', step: 'start', phone: '', label: '', code: '', secret: '', uri: '',
                destination: '', error: '', link: '', command: '', botUsername: '', telegramStatus: 'idle',
                telegramChat: null,
            },
            telegramTimer: null, telegramEpoch: 0, destroyed: false,
            codesOpen: false, generatedCodes: [], codesAck: false,
        }
    },
    computed: {
        hasFactors() { return (this.state?.factors ?? []).length > 0 },
        visibleSectionCount() {
            if (!this.state) return 0
            const types = [
                ['totp', this.settings.show_totp],
                ['sms', this.settings.show_sms],
                ['email', this.settings.show_email],
                ['telegram', this.settings.show_telegram],
            ]
            let count = types.filter(([type, shown]) => shown
                && (this.canAdd(type) || this.factorsOf(type).length > 0)).length
            if (this.settings.show_backup_codes && this.hasFactors) count += 1
            return count
        },
        setupTitle() {
            return this.setup.method === 'totp' ? 'Ajouter une application d’authentification'
                : this.setup.method === 'sms' ? 'Ajouter un numéro SMS'
                    : this.setup.method === 'telegram' ? 'Associer Telegram' : 'Activer le code par e-mail'
        },
        isSetupTelegram() {
            return this.setup.method === 'telegram'
        },
        setupStartText() {
            if (this.setup.method === 'telegram') return 'Afficher le lien Telegram'

            return this.setup.method === 'totp' ? 'Continuer' : 'Envoyer le code'
        },
    },
    mounted() { if (this.authenticated) this.load() },
    beforeUnmount() {
        this.destroyed = true
        this.stopTelegramPolling()
    },
    methods: {
        methodLabel(method) {
            return method === 'totp' ? 'TOTP' : method === 'sms' ? 'SMS'
                : method === 'telegram' ? 'Telegram' : 'E-mail'
        },
        factorsOf(type) { return (this.state?.factors ?? []).filter(factor => factor.type === type) },
        canAdd(type) { return (this.state?.available_methods ?? []).includes(type) },
        async load() {
            this.loading = true
            this.loadError = ''
            try { this.state = await this.stores.useMfaStore().load() }
            catch (error) { this.loadError = error?.message ?? 'Impossible de charger la double authentification.' }
            finally { this.loading = false }
        },
        ensureReauth() {
            if (this.state?.reauth?.recent) return Promise.resolve(true)
            this.reauthStatus = this.state.reauth
            this.reauthOpen = true
            return new Promise(resolve => { this.reauthResolve = resolve })
        },
        finishReauth() {
            this.reauthOpen = false
            if (this.reauthResolve) this.reauthResolve(true)
            this.reauthResolve = null
            this.load()
        },
        closeReauth() {
            this.reauthOpen = false
            if (this.reauthResolve) this.reauthResolve(false)
            this.reauthResolve = null
        },
        async openAdd(method) {
            if (this.busy) return
            if (!await this.ensureReauth()) return
            this.stopTelegramPolling()
            this.setup = {
                open: true, method, step: 'start', phone: '', label: '', code: '', secret: '', uri: '',
                destination: '', error: '', link: '', command: '', botUsername: '', telegramStatus: 'idle',
                telegramChat: null,
            }
            if (method === 'totp') {
                await this.startSetup()
            }
        },
        async startSetup() {
            if (this.busy) return
            this.busy = true
            this.setup.error = ''
            this.stopTelegramPolling()
            this.setup.telegramStatus = 'idle'
            this.setup.telegramChat = null
            try {
                const result = await this.stores.useMfaStore().start(this.setup.method, this.setup.phone, this.setup.label)
                this.setup.secret = result.secret ?? ''
                this.setup.uri = result.uri ?? ''
                this.setup.destination = result.destination ?? ''
                this.setup.link = result.link ?? ''
                this.setup.command = result.command ?? ''
                this.setup.botUsername = result.bot_username ?? ''
                this.setup.label = result.label ?? this.setup.label
                this.setup.step = 'confirm'
                if (this.isSetupTelegram) {
                    this.setup.telegramStatus = 'waiting'
                    this.scheduleSetupTelegramPoll(500)
                }
            } catch (error) {
                this.setup.error = error?.message ?? 'La configuration a échoué.'
            } finally {
                this.busy = false
            }
        },
        async confirmSetup() {
            if (this.busy) return
            const telegram = this.isSetupTelegram
            if (!telegram && this.setup.code.length < 6) return
            this.busy = true
            this.setup.error = ''
            this.stopTelegramPolling()
            try {
                await this.stores.useMfaStore().confirm(
                    this.setup.method, telegram ? '' : this.setup.code, this.setup.label,
                )
                // Libérer l'état avant de fermer : closeSetup refuse tant que busy est vrai.
                this.busy = false
                this.closeSetup()
                await this.load()
            } catch (error) {
                this.setup.error = error?.message ?? 'Le code est invalide ou expiré.'
                if (telegram && /expiré|utilisée/.test(String(this.setup.error))) {
                    this.setup.telegramStatus = 'expired'
                }
            } finally {
                this.busy = false
            }
        },
        closeSetup() {
            if (this.busy) return
            this.stopTelegramPolling()
            this.setup = {
                open: false, method: 'totp', step: 'start', phone: '', label: '', code: '', secret: '', uri: '',
                destination: '', error: '', link: '', command: '', botUsername: '', telegramStatus: 'idle',
                telegramChat: null,
            }
        },
        scheduleSetupTelegramPoll(delay = 2000) {
            this.clearSetupTelegramTimer()
            if (this.destroyed || !this.setup.open || this.setup.method !== 'telegram'
                || this.setup.telegramStatus !== 'waiting') return
            this.telegramTimer = setTimeout(() => {
                this.telegramTimer = null
                this.pollSetupTelegram()
            }, delay)
        },
        clearSetupTelegramTimer() {
            if (this.telegramTimer) {
                clearTimeout(this.telegramTimer)
                this.telegramTimer = null
            }
        },
        stopTelegramPolling() {
            this.clearSetupTelegramTimer()
            this.telegramEpoch += 1
        },
        async pollSetupTelegram() {
            if (this.destroyed || !this.setup.open || this.setup.method !== 'telegram') return
            const epoch = this.telegramEpoch
            try {
                const result = await this.stores.useMfaStore().mfaTelegramPoll()
                if (this.destroyed || epoch !== this.telegramEpoch) return
                if (!this.setup.open || this.setup.method !== 'telegram') return
                this.setup.error = ''
                const status = String(result?.status ?? 'expired')
                if (status === 'waiting') {
                    this.setup.telegramStatus = 'waiting'
                    this.setup.telegramChat = null
                    this.scheduleSetupTelegramPoll()
                    return
                }
                if (status === 'proposed') {
                    this.setup.telegramStatus = 'proposed'
                    this.setup.telegramChat = result.chat ?? null
                    return
                }
                this.setup.telegramStatus = 'expired'
                this.setup.telegramChat = null
            } catch (error) {
                if (this.destroyed || epoch !== this.telegramEpoch) return
                this.setup.error = error?.message ?? 'La relève Telegram a échoué.'
                this.scheduleSetupTelegramPoll(5000)
            }
        },
        async removeFactor(factor) {
            if (this.busy) return
            const label = factor.label || this.methodLabel(factor.type)
            if (!await this.askYesNoAsync(`Supprimer le moyen « ${label} » ?`)) return
            if (!await this.ensureReauth()) return
            this.busy = true
            try {
                this.state = await this.stores.useMfaStore().remove(factor.id)
            } catch (error) {
                this.loadError = error?.message ?? 'La suppression a échoué.'
            } finally {
                this.busy = false
            }
        },
        async generateCodes() {
            if (this.busy) return
            if (!await this.ensureReauth()) return
            this.busy = true
            try {
                const result = await this.stores.useMfaStore().backupCodes()
                this.generatedCodes = result.codes ?? []
                this.codesAck = false
                this.codesOpen = true
                await this.load()
            } catch (error) {
                this.loadError = error?.message ?? 'La génération des codes a échoué.'
            } finally {
                this.busy = false
            }
        },
        closeCodes() {
            if (!this.codesAck) return
            this.codesOpen = false
            this.generatedCodes = []
            this.codesAck = false
            this.load()
        },
        copyCodes() {
            navigator.clipboard?.writeText(this.generatedCodes.join('\n')).catch(() => {})
        },
        downloadCodes() {
            const blob = new Blob([this.generatedCodes.join('\n') + '\n'], { type: 'text/plain' })
            const link = document.createElement('a')
            link.href = URL.createObjectURL(blob)
            link.download = 'codes-secours-mfa.txt'
            link.click()
            URL.revokeObjectURL(link.href)
        },
        async cancelEmailChange() {
            if (this.busy) return
            if (!await this.askYesNoAsync('Annuler le changement d’adresse en attente ?')) return
            this.busy = true
            try { await this.stores.useMfaStore().cancelEmailChange(); await this.load() }
            finally { this.busy = false }
        },
    },
}
</script>
