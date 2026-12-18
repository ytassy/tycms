<template>
    <div class="mfa-challenge">
        <p v-if="error" class="alert alert-warning" role="alert">{{ error }}</p>
        <p v-if="notice" class="alert alert-info" role="status">{{ notice }}</p>

        <template v-if="mode === 'verify'">
            <p class="text-body-secondary mb-3">
                Compte : <strong>{{ email }}</strong>.
                <template v-if="isVerifyTelegram">Validez la demande dans Telegram pour terminer la connexion.</template>
                <template v-else>Saisissez un code pour terminer la connexion.</template>
            </p>

            <div v-if="methods.length > 1 && !backup" class="mb-3">
                <label class="form-label" for="mfa-factor">Moyen de vérification</label>
                <select id="mfa-factor" v-model="selectedFactorId" class="form-select" :disabled="busy" @change="onFactorChange">
                    <option v-for="factor in methods" :key="factor.factor_id" :value="factor.factor_id">
                        {{ factor.label }}{{ factor.destination ? ` — ${factor.destination}` : '' }}
                    </option>
                </select>
            </div>
            <p v-else-if="currentFactor && !backup" class="small text-body-secondary mb-2">
                {{ currentFactor.label }}<template v-if="currentFactor.destination"> — {{ currentFactor.destination }}</template>
            </p>

            <div v-if="backupCodesRemaining > 0" class="mb-2">
                <button v-if="!backup" type="button" class="btn btn-link px-0" :disabled="busy" @click="useBackup">
                    Utiliser un code de secours
                </button>
                <button v-else-if="currentFactor" type="button" class="btn btn-link px-0" :disabled="busy" @click="useFactor">
                    Revenir au code initial
                </button>
            </div>
            <p v-if="backup" class="alert alert-info py-2 small" role="status">
                Saisissez l’un de vos codes de secours au format XXXXX-XXXXX.
            </p>

            <div v-if="isVerifyTelegram" class="mb-3">
                <p v-if="telegramStatus === 'pending'" class="mb-2">
                    Choisissez ce numéro dans Telegram :
                    <strong class="fs-2 d-inline-block ms-2">{{ telegramTarget }}</strong>
                </p>
                <p v-else-if="telegramStatus === 'approved'" class="small text-body-secondary mb-2" role="status">
                    Validation reçue. Finalisation de la connexion…
                </p>
                <p v-else-if="telegramStatus === 'rejected'" class="alert alert-warning py-2 small mb-2" role="alert">
                    Demande refusée ou annulée. Vous pouvez demander une nouvelle demande.
                </p>
                <p v-else-if="telegramStatus === 'expired'" class="alert alert-warning py-2 small mb-2" role="alert">
                    Demande expirée. Demandez une nouvelle demande.
                </p>
                <p v-else-if="telegramStatus === 'loading'" class="small text-body-secondary mb-2" role="status">
                    Vérification de la demande Telegram…
                </p>
                <p v-else class="small text-body-secondary mb-2">
                    Aucune demande Telegram active.
                </p>

                <button v-if="canStartTelegram" type="button"
                    class="btn btn-outline-secondary" :disabled="busy" @click="startTelegram">
                    {{ telegramStatus === 'idle' ? 'Recevoir la demande' : 'Recevoir une nouvelle demande' }}
                </button>
                <p v-if="telegramStatus === 'pending'" class="small text-body-secondary mt-2 mb-0" role="status">
                    En attente de validation dans Telegram…
                </p>
            </div>

            <div v-if="needsSend" class="mb-3">
                <button type="button" class="btn btn-outline-secondary" :disabled="busy || countdown > 0" @click="sendCode">
                    {{ countdown > 0 ? `Nouveau code dans ${countdown} s` : 'Recevoir un code' }}
                </button>
                <span v-if="sent" class="small text-body-secondary ms-2">Code envoyé.</span>
            </div>

            <div v-if="!isVerifyTelegram" class="mb-3">
                <label class="form-label" for="mfa-code">{{ backup ? 'Code de secours' : 'Code' }}</label>
                <input id="mfa-code" ref="codeInput" v-model="code" class="form-control form-control-lg" inputmode="numeric"
                    autocomplete="one-time-code" maxlength="12" autofocus :disabled="busy || (needsSend && !sent)"
                    @keyup.enter="verify">
            </div>

            <button v-if="!isVerifyTelegram" type="button" class="btn btn-primary" :disabled="busy || !code" @click="verify">
                Valider
            </button>

            <p class="mt-4 mb-0">
                <button type="button" class="btn btn-link px-0 text-body-secondary" :disabled="busy" @click="cancel">
                    Annuler et revenir à la connexion
                </button>
            </p>
        </template>

        <template v-else>
            <p class="text-body-secondary mb-3">
                Un moyen de double authentification doit être activé pour le compte <strong>{{ email }}</strong>.
            </p>

            <div v-if="step === 'choose'">
                <h2 class="h5">Choisir un moyen</h2>
                <div class="d-grid gap-2">
                    <button v-for="method in enrollMethods" :key="method" type="button"
                        class="btn btn-outline-primary text-start" :disabled="busy" @click="chooseMethod(method)">
                        {{ methodLabel(method) }}
                    </button>
                </div>
            </div>

            <div v-else-if="step === 'configure'">
                <h2 class="h5">{{ methodLabel(enrollMethod) }}</h2>

                <div v-if="enrollMethod === 'sms'" class="mb-3">
                    <label class="form-label" for="mfa-phone">Numéro de téléphone</label>
                    <input id="mfa-phone" v-model="phone" class="form-control" inputmode="tel"
                        placeholder="+33612345678" :disabled="busy">
                    <p class="form-text">Format international obligatoire.</p>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="mfa-label">Nom du moyen (facultatif)</label>
                    <input id="mfa-label" v-model="label" class="form-control" maxlength="100" :disabled="busy"
                        :placeholder="defaultLabel">
                </div>
                <p v-if="enrollMethod === 'telegram'" class="small text-body-secondary">
                    Le lien direct et la commande manuelle seront affichés à l’étape suivante.
                </p>

                <button type="button" class="btn btn-primary" :disabled="busy || (enrollMethod === 'sms' && !phone)"
                    @click="startEnrollment">
                    {{ enrollStartText }}
                </button>
            </div>

            <div v-else-if="step === 'confirm'">
                <h2 class="h5">{{ methodLabel(enrollMethod) }}</h2>

                <template v-if="isEnrollmentTelegram">
                    <TelegramLink v-if="setup.link && setup.command" :link="setup.link" :command="setup.command"
                        :bot-username="setup.bot_username ?? ''" />
                    <div class="mt-3">
                        <p v-if="telegramStatus === 'waiting' || telegramStatus === 'idle'" class="small text-body-secondary mb-2" role="status">
                            En attente de l’ouverture du lien dans Telegram…
                        </p>
                        <template v-else-if="telegramStatus === 'proposed' && telegramChat">
                            <p class="mb-1">
                                Chat proposé :
                                <strong>{{ telegramChat.name }}</strong>
                                <span v-if="telegramChat.username"> (@{{ telegramChat.username }})</span>
                            </p>
                            <p class="small text-body-secondary">
                                Vérifiez qu’il s’agit bien de votre compte Telegram, puis confirmez l’association.
                            </p>
                            <button type="button" class="btn btn-primary" :disabled="busy" @click="confirmEnrollment">
                                Confirmer l’association
                            </button>
                        </template>
                        <template v-else-if="telegramStatus === 'expired'">
                            <p class="alert alert-warning py-2 small" role="alert">
                                Ce lien d’association a expiré.
                            </p>
                            <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="startEnrollment">
                                Recevoir un nouveau lien
                            </button>
                        </template>
                    </div>
                </template>

                <template v-else>
                    <div v-if="enrollMethod === 'totp'" class="my-3">
                        <MfaAppLinks />
                        <div class="text-center">
                            <QrCode v-if="setup.uri" :value="setup.uri" />
                            <p class="small text-body-secondary mt-2 mb-1">Scannez ce QR code avec votre application, puis saisissez le code généré.</p>
                            <p class="small mb-0">Ou saisissez le secret : <code>{{ setup.secret }}</code></p>
                        </div>
                    </div>
                    <p v-if="setup.destination" class="small text-body-secondary">
                        Code envoyé à {{ setup.destination }}.
                    </p>

                    <div class="mb-3">
                        <label class="form-label" for="mfa-enroll-code">Code de vérification</label>
                        <input id="mfa-enroll-code" v-model="code" class="form-control form-control-lg" inputmode="numeric"
                            autocomplete="one-time-code" maxlength="6" autofocus :disabled="busy" @keyup.enter="confirmEnrollment">
                    </div>

                    <button type="button" class="btn btn-primary" :disabled="busy || code.length < 6" @click="confirmEnrollment">
                        Activer ce moyen
                    </button>
                </template>
            </div>

            <div v-else-if="step === 'backup'">
                <h2 class="h5">Codes de secours</h2>
                <p class="small text-body-secondary">
                    Conservez ces codes hors ligne. Ils permettent de vous connecter si vous perdez votre moyen principal.
                    Imprimez-les ou rangez-les dans un endroit sûr, et ne les conservez pas à côté de votre mot de passe.
                </p>
                <ul class="list-unstyled font-monospace">
                    <li v-for="item in backupCodes" :key="item">{{ item }}</li>
                </ul>
                <div class="d-flex gap-2 mb-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="copyCodes">Copier</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="downloadCodes">Télécharger</button>
                </div>
                <label class="form-check mb-3">
                    <input v-model="backupAck" type="checkbox" class="form-check-input">
                    J’ai bien récupéré mes codes
                </label>
                <button type="button" class="btn btn-primary" :disabled="!backupAck" @click="finishEnrollment">
                    Continuer
                </button>
            </div>

            <p v-if="step === 'choose'" class="mt-4 mb-0">
                <button type="button" class="btn btn-link px-0 text-body-secondary" :disabled="busy" @click="cancel">
                    Annuler et revenir à la connexion
                </button>
            </p>
        </template>
    </div>
</template>

<script>
import QrCode from '../features/mfa/QrCode.vue'
import MfaAppLinks from '../features/mfa/MfaAppLinks.vue'
import TelegramLink from '../features/mfa/TelegramLink.vue'

export default {
    components: { QrCode, MfaAppLinks, TelegramLink },
    props: {
        mode: { type: String, required: true },
        email: { type: String, default: '' },
        methods: { type: Array, default: () => [] },
        enroll_methods: { type: Array, default: () => [] },
        default_method: { type: String, default: 'totp' },
        default_factor_id: { type: [Number, String], default: null },
        backup_codes_remaining: { type: Number, default: 0 },
        required: { type: Boolean, default: false },
        sso_exempt: { type: Boolean, default: false },
        expires_at: { type: Number, default: 0 },
        login_url: { type: String, default: '/login-fb' },
        cancel_url: { type: String, default: '/auth/api/mfa/cancel' },
    },
    data() {
        return {
            busy: false, error: '', notice: '',
            selectedFactorId: this.default_factor_id,
            code: '', sent: false, countdown: 0, backup: false,
            step: 'choose', enrollMethod: this.enroll_methods[0] ?? 'totp',
            setup: {}, phone: '', label: '', backupCodes: [], backupAck: false,
            timer: null,
            telegramStatus: 'idle', telegramTarget: '', telegramChat: null,
            telegramTimer: null, telegramEpoch: 0, destroyed: false,
        }
    },
    computed: {
        enrollMethods() { return this.enroll_methods.length ? this.enroll_methods : ['totp'] },
        backupCodesRemaining() { return Number(this.backup_codes_remaining ?? 0) },
        currentFactor() { return this.methods.find(item => item.factor_id === this.selectedFactorId) ?? null },
        selectedType() { return this.backup ? 'backup' : (this.currentFactor?.type ?? 'totp') },
        needsSend() { return ['sms', 'email'].includes(this.selectedType) },
        needsEnrollmentSend() { return ['sms', 'email'].includes(this.enrollMethod) },
        isVerifyTelegram() {
            return this.mode === 'verify' && !this.backup && this.selectedType === 'telegram'
        },
        isEnrollmentTelegram() {
            return this.mode === 'enroll' && this.step === 'confirm' && this.enrollMethod === 'telegram'
        },
        canStartTelegram() {
            return ['idle', 'rejected', 'expired'].includes(this.telegramStatus)
        },
        enrollStartText() {
            if (this.enrollMethod === 'telegram') return 'Afficher le lien Telegram'

            return this.needsEnrollmentSend ? 'Envoyer le code' : 'Continuer'
        },
        defaultLabel() {
            return this.enrollMethod === 'totp' ? 'Application d’authentification'
                : this.enrollMethod === 'sms' ? 'SMS'
                    : this.enrollMethod === 'telegram' ? 'Telegram' : 'E-mail'
        },
    },
    mounted() {
        this.destroyed = false
        if (this.mode === 'verify' && this.methods.length === 0 && this.backup_codes_remaining > 0) {
            this.backup = true
            this.sent = true
        }
        if (this.mode === 'verify' && !this.backup && this.selectedType === 'telegram') {
            this.initVerifyTelegram()
        }
    },
    beforeUnmount() {
        if (this.timer) clearInterval(this.timer)
        this.destroyed = true
        this.stopTelegramPolling()
        this.code = ''
        this.setup = {}
        this.backupCodes = []
    },
    methods: {
        methodLabel(method) {
            return method === 'totp' ? 'Application d’authentification (TOTP)'
                : method === 'sms' ? 'Code par SMS'
                    : method === 'telegram' ? 'Telegram' : 'Code par e-mail'
        },
        resetCode() {
            this.code = ''
            this.sent = false
            this.countdown = 0
            if (this.timer) clearInterval(this.timer)
        },
        onFactorChange() {
            this.resetCode()
            this.stopTelegramPolling()
            this.telegramStatus = 'idle'
            this.telegramTarget = ''
            this.telegramChat = null
            this.error = ''
            if (this.mode === 'verify' && !this.backup && this.selectedType === 'telegram') {
                this.initVerifyTelegram()
            }
        },
        useBackup() {
            this.stopTelegramPolling()
            this.telegramStatus = 'idle'
            this.telegramTarget = ''
            this.telegramChat = null
            this.backup = true
            this.sent = true
            this.code = ''
            this.notice = ''
            this.$nextTick(() => this.$refs.codeInput?.focus())
        },
        useFactor() {
            this.backup = false
            this.sent = false
            this.code = ''
            this.notice = ''
            if (this.mode === 'verify' && this.selectedType === 'telegram') {
                this.initVerifyTelegram()
            }
            this.$nextTick(() => this.$refs.codeInput?.focus())
        },
        async sendCode() {
            if (this.busy || !this.currentFactor) return
            this.busy = true
            this.error = ''
            try {
                const result = await this.stores.useMfaChallengeStore().send(this.currentFactor.type, this.currentFactor.factor_id)
                this.sent = true
                this.notice = result.destination ? `Code envoyé à ${result.destination}.` : 'Code envoyé.'
                this.countdown = 60
                this.timer = setInterval(() => {
                    this.countdown -= 1
                    if (this.countdown <= 0) { clearInterval(this.timer); this.timer = null }
                }, 1000)
            } catch (error) {
                this.error = error?.message ?? 'L’envoi du code a échoué.'
            } finally {
                this.busy = false
            }
        },
        async verify() {
            if (this.busy || !this.code) return
            this.busy = true
            this.error = ''
            try {
                const result = await this.stores.useMfaChallengeStore().verify(this.selectedType, this.currentFactor?.factor_id ?? null, this.code)
                this.code = ''
                window.location.assign(result.url)
            } catch (error) {
                this.error = error?.message ?? 'Code invalide ou expiré.'
            } finally {
                this.busy = false
            }
        },
        async initVerifyTelegram() {
            this.stopTelegramPolling()
            this.telegramStatus = 'loading'
            this.telegramTarget = ''
            this.telegramChat = null
            const epoch = this.telegramEpoch
            try {
                const result = await this.stores.useMfaChallengeStore().telegramPoll()
                if (this.destroyed || epoch !== this.telegramEpoch) return
                const autoStart = this.methods.length === 1 && this.backupCodesRemaining === 0
                await this.applyVerifyTelegram(result, autoStart)
            } catch (error) {
                if (this.destroyed || epoch !== this.telegramEpoch) return
                this.telegramStatus = 'idle'
                this.error = error?.message ?? 'La demande Telegram est indisponible.'
            }
        },
        async startTelegram() {
            if (this.busy || !this.currentFactor) return
            this.busy = true
            this.error = ''
            this.stopTelegramPolling()
            this.telegramStatus = 'loading'
            try {
                const result = await this.stores.useMfaChallengeStore()
                    .telegramStart(this.currentFactor.factor_id)
                if (this.destroyed) return
                this.telegramTarget = String(result.target ?? '')
                this.telegramStatus = this.telegramTarget !== '' ? 'pending' : 'expired'
                if (this.telegramStatus === 'pending') this.scheduleTelegramPoll()
            } catch (error) {
                if (this.destroyed) return
                this.error = error?.message ?? 'La demande Telegram a échoué.'
                this.telegramStatus = 'idle'
                if (String(this.error).includes('déjà été validée')) {
                    this.busy = false
                    await this.initVerifyTelegram()
                    return
                }
            } finally {
                this.busy = false
            }
        },
        async pollTelegram() {
            if (this.destroyed) return
            const verify = this.isVerifyTelegram
            const enroll = this.isEnrollmentTelegram
            if (!verify && !enroll) return
            const epoch = this.telegramEpoch
            try {
                const result = await this.stores.useMfaChallengeStore().telegramPoll()
                if (this.destroyed || epoch !== this.telegramEpoch) return
                if (verify && this.isVerifyTelegram) {
                    await this.applyVerifyTelegram(result, false)
                } else if (enroll && this.isEnrollmentTelegram) {
                    this.applyEnrollmentTelegram(result)
                }
            } catch (error) {
                if (this.destroyed || epoch !== this.telegramEpoch) return
                this.error = error?.message ?? 'La relève Telegram a échoué.'
                this.scheduleTelegramPoll(5000)
            }
        },
        scheduleTelegramPoll(delay = 2000) {
            this.clearTelegramTimer()
            if (this.destroyed) return
            if (this.isVerifyTelegram && this.telegramStatus !== 'pending') return
            if (this.isEnrollmentTelegram && this.telegramStatus !== 'waiting') return
            if (!this.isVerifyTelegram && !this.isEnrollmentTelegram) return
            this.telegramTimer = setTimeout(() => {
                this.telegramTimer = null
                this.pollTelegram()
            }, delay)
        },
        clearTelegramTimer() {
            if (this.telegramTimer) {
                clearTimeout(this.telegramTimer)
                this.telegramTimer = null
            }
        },
        stopTelegramPolling() {
            this.clearTelegramTimer()
            this.telegramEpoch += 1
        },
        async applyVerifyTelegram(result, autoStart = false) {
            this.error = ''
            const status = String(result?.status ?? 'idle')
            if (status === 'pending') {
                const target = String(result.target ?? '')
                if (target === '') {
                    this.telegramStatus = 'expired'
                    this.telegramTarget = ''
                    return
                }
                this.telegramStatus = 'pending'
                this.telegramTarget = target
                this.telegramChat = null
                this.error = ''
                this.scheduleTelegramPoll()
                return
            }
            if (status === 'approved') {
                this.telegramStatus = 'approved'
                this.telegramTarget = ''
                this.error = ''
                await this.completeTelegramVerify()
                return
            }
            if (status === 'rejected') {
                this.telegramStatus = 'rejected'
                this.telegramTarget = ''
                return
            }
            if (status === 'expired' || status === 'consumed') {
                this.telegramStatus = 'expired'
                this.telegramTarget = ''
                return
            }
            this.telegramStatus = 'idle'
            this.telegramTarget = ''
            if (autoStart) await this.startTelegram()
        },
        async completeTelegramVerify() {
            if (this.busy) return
            this.busy = true
            this.error = ''
            this.stopTelegramPolling()
            try {
                const result = await this.stores.useMfaChallengeStore().telegramComplete()
                if (this.destroyed) return
                window.location.assign(result.url)
            } catch (error) {
                if (this.destroyed) return
                this.error = error?.message ?? 'La connexion n’a pas pu être finalisée.'
                this.telegramStatus = 'expired'
            } finally {
                this.busy = false
            }
        },
        applyEnrollmentTelegram(result) {
            this.error = ''
            const status = String(result?.status ?? 'expired')
            if (status === 'waiting') {
                this.telegramStatus = 'waiting'
                this.telegramChat = null
                this.scheduleTelegramPoll()
                return
            }
            if (status === 'proposed') {
                this.telegramStatus = 'proposed'
                this.telegramChat = result.chat ?? null
                return
            }
            this.telegramStatus = 'expired'
            this.telegramChat = null
        },
        chooseMethod(method) {
            this.stopTelegramPolling()
            this.telegramStatus = 'idle'
            this.telegramTarget = ''
            this.telegramChat = null
            this.enrollMethod = method
            this.step = 'configure'
            this.setup = {}
            this.code = ''
            this.error = ''
        },
        async startEnrollment() {
            if (this.busy) return
            this.busy = true
            this.error = ''
            this.stopTelegramPolling()
            this.telegramStatus = 'idle'
            this.telegramTarget = ''
            this.telegramChat = null
            try {
                const result = await this.stores.useMfaChallengeStore().enrollStart(
                    this.enrollMethod, this.phone, this.label,
                )
                this.setup = result
                this.step = 'confirm'
                this.notice = result.destination ? `Code envoyé à ${result.destination}.` : ''
                if (this.isEnrollmentTelegram) {
                    this.telegramStatus = 'waiting'
                    this.scheduleTelegramPoll(500)
                }
            } catch (error) {
                this.error = error?.message ?? 'La configuration a échoué.'
            } finally {
                this.busy = false
            }
        },
        async confirmEnrollment() {
            if (this.busy) return
            const telegram = this.isEnrollmentTelegram
            if (!telegram && this.code.length < 6) return
            this.busy = true
            this.error = ''
            this.stopTelegramPolling()
            try {
                const result = await this.stores.useMfaChallengeStore().enrollConfirm(
                    this.enrollMethod, telegram ? '' : this.code, this.label,
                )
                this.code = ''
                if (Array.isArray(result.backup_codes) && result.backup_codes.length > 0) {
                    this.backupCodes = result.backup_codes
                    this.step = 'backup'
                    this.telegramStatus = 'idle'
                    this.setup = { url: result.url }
                } else {
                    window.location.assign(result.url)
                }
            } catch (error) {
                this.error = error?.message ?? 'Le code est invalide ou expiré.'
                if (telegram && /expiré|utilisée/.test(String(this.error))) {
                    this.telegramStatus = 'expired'
                }
            } finally {
                this.busy = false
            }
        },
        finishEnrollment() {
            if (!this.backupAck) return
            window.location.assign(this.setup.url)
        },
        copyCodes() {
            navigator.clipboard?.writeText(this.backupCodes.join('\n')).catch(() => {})
        },
        downloadCodes() {
            const blob = new Blob([this.backupCodes.join('\n') + '\n'], { type: 'text/plain' })
            const link = document.createElement('a')
            link.href = URL.createObjectURL(blob)
            link.download = 'codes-secours-mfa.txt'
            link.click()
            URL.revokeObjectURL(link.href)
        },
        async cancel() {
            if (this.busy) return
            this.busy = true
            this.error = ''
            this.stopTelegramPolling()
            try {
                const result = await this.stores.useMfaChallengeStore().cancel()
                window.location.assign(result.url ?? this.login_url)
            } catch (error) {
                this.error = error?.message ?? 'L’annulation a échoué.'
                this.busy = false
            }
        },
    },
}
</script>
