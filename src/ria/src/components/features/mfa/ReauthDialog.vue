<template>
    <modal :visible="visible" width="520px" :z-index="1200" closable @close="close">
        <template #header>Confirmer votre identité</template>
        <template #body>
            <p class="text-body-secondary">
                Cette action modifie la sécurité de votre compte. Confirmez avec un moyen récent.
            </p>

            <div v-if="error || localError" class="alert alert-warning" role="alert">{{ error || localError }}</div>

            <div v-if="methods.includes('mfa')" class="mb-3">
                <label class="form-label" for="reauth-factor">Moyen</label>
                <select id="reauth-factor" v-model="factorId" class="form-select" :disabled="busy" @change="resetFactor">
                    <option v-for="factor in status.factors" :key="factor.id" :value="factor.id">
                        {{ factor.label }}{{ factor.destination ? ` — ${factor.destination}` : '' }}
                    </option>
                </select>
            </div>

            <div v-if="!methods.includes('mfa') && methods.includes('password')" class="mb-3">
                <label class="form-label" for="reauth-password">Mot de passe actuel</label>
                <input id="reauth-password" v-model="password" type="password" class="form-control"
                    autocomplete="current-password" :disabled="busy">
            </div>

            <div v-if="isTelegramFactor" class="mb-3">
                <p v-if="telegramStatus === 'pending'" class="mb-2">
                    Choisissez ce numéro dans Telegram :
                    <strong class="fs-4 d-inline-block ms-2">{{ telegramTarget }}</strong>
                </p>
                <p v-else-if="telegramStatus === 'approved'" class="small text-body-secondary mb-2" role="status">
                    Validation reçue. Finalisation de la confirmation…
                </p>
                <p v-else-if="telegramStatus === 'rejected'" class="alert alert-warning py-2 small mb-2" role="alert">
                    Demande refusée ou annulée.
                </p>
                <p v-else-if="telegramStatus === 'expired'" class="alert alert-warning py-2 small mb-2" role="alert">
                    Demande expirée.
                </p>
                <p v-else-if="telegramStatus === 'loading'" class="small text-body-secondary mb-2" role="status">
                    Vérification de la demande Telegram…
                </p>
                <p v-else class="small text-body-secondary mb-2">
                    Aucune demande Telegram active.
                </p>

                <button v-if="canStartTelegram" type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy"
                    @click="startTelegramReauth">
                    {{ telegramStatus === 'idle' ? 'Recevoir la demande' : 'Recevoir une nouvelle demande' }}
                </button>
                <p v-if="telegramStatus === 'pending'" class="small text-body-secondary mt-2 mb-0" role="status">
                    En attente de validation dans Telegram…
                </p>
            </div>

            <div v-if="methods.includes('backup') && !backup" class="mb-2">
                <button type="button" class="btn btn-link px-0" :disabled="busy" @click="useBackup">
                    Utiliser un code de secours
                </button>
            </div>

            <div v-if="!isTelegramFactor && (methods.includes('mfa') || methods.includes('backup'))" class="mb-3">
                <div v-if="needsSend" class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy || sent"
                        @click="sendCode">
                        Recevoir un code
                    </button>
                    <span v-if="sent" class="small text-body-secondary">Code envoyé {{ destination ? `à ${destination}` : '' }}.</span>
                </div>
                <label class="form-label" for="reauth-code">{{ backup ? 'Code de secours' : 'Code' }}</label>
                <input id="reauth-code" v-model="code" class="form-control" inputmode="numeric"
                    autocomplete="one-time-code" maxlength="12" :disabled="busy || (needsSend && !sent)">
                <p class="form-text mb-0">Code à six chiffres ou code de secours au format XXXXX-XXXXX.</p>
            </div>

            <div v-if="methods.includes('sso')" class="mt-3">
                <p class="small text-body-secondary">Ou confirmez avec une identité déjà associée :</p>
                <button v-for="provider in status.sso_providers" :key="provider.id" type="button"
                    class="btn btn-outline-secondary d-block mb-2" :disabled="busy" @click="confirmSso(provider)">
                    Continuer avec {{ provider.name }}
                </button>
            </div>

            <div class="border-top mt-3 pt-3">
                <p class="small text-body-secondary mb-2">
                    Vous venez de vous connecter ? Cette session ne suffit pas pour cette action.
                    Reconnectez-vous : vous reviendrez sur cette page avec une preuve récente.
                </p>
                <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy" @click="reconnect">
                    Se reconnecter
                </button>
            </div>
        </template>
        <template #footer>
            <button type="button" class="btn btn-outline-secondary esc" :disabled="busy" @click="close">Annuler</button>
            <button v-if="(methods.includes('mfa') || methods.includes('password') || methods.includes('backup')) && !isTelegramFactor"
                type="button" class="btn btn-primary ctrl-s ms-2" :disabled="busy || (!password && !code)" @click="submit">
                Confirmer
            </button>
        </template>
    </modal>
</template>

<script>
export default {
    props: {
        visible: { type: Boolean, default: false },
        status: { type: Object, default: () => ({ recent: false, methods: [], factors: [], sso_providers: [] }) },
        error: { type: String, default: '' },
    },
    emits: ['close', 'done'],
    data() {
        const status = this.status ?? {}
        const methods = status.methods ?? []
        const factors = status.factors ?? []
        return {
            methods,
            factorId: factors[0]?.id ?? null,
            password: '',
            code: '',
            sent: false,
            destination: '',
            backup: false,
            busy: false,
            localError: '',
            telegramStatus: 'idle', telegramTarget: '', telegramTimer: null, telegramEpoch: 0,
            destroyed: false,
        }
    },
    computed: {
        factor() { return (this.status?.factors ?? []).find(item => item.id === this.factorId) ?? null },
        factorType() { return this.backup ? 'backup' : (this.factor?.type ?? '') },
        needsSend() { return ['sms', 'email'].includes(this.factorType) },
        isTelegramFactor() {
            return this.methods.includes('mfa') && !this.backup && this.factorType === 'telegram'
        },
        canStartTelegram() {
            return ['idle', 'rejected', 'expired'].includes(this.telegramStatus)
        },
    },
    watch: {
        status: {
            immediate: true,
            handler(value) {
                const status = value ?? {}
                this.methods = status.methods ?? []
                const factors = status.factors ?? []
                if (!factors.some(factor => factor.id === this.factorId)) {
                    this.factorId = factors[0]?.id ?? null
                    this.resetFactor()
                }
            },
        },
        visible(value) {
            if (!value) {
                this.stopTelegramPolling()
                return
            }
            this.localError = ''
            this.password = ''
            this.code = ''
            this.resetFactor()
        },
    },
    beforeUnmount() {
        this.destroyed = true
        this.stopTelegramPolling()
    },
    methods: {
        close() {
            if (this.busy) return
            this.stopTelegramPolling()
            this.$emit('close')
        },
        resetFactor() {
            this.stopTelegramPolling()
            this.telegramStatus = 'idle'
            this.telegramTarget = ''
            this.sent = false
            this.destination = ''
            this.code = ''
            this.backup = false
        },
        useBackup() {
            this.stopTelegramPolling()
            this.telegramStatus = 'idle'
            this.telegramTarget = ''
            this.backup = true
            this.code = ''
            this.sent = true
        },
        async sendCode() {
            if (this.busy || !this.factor) return
            this.busy = true
            this.localError = ''
            try {
                const result = await this.stores.useMfaStore().reauthSend(this.factor.id)
                this.sent = true
                this.destination = result.destination ?? ''
            } catch (error) {
                this.localError = error?.message ?? 'L’envoi du code a échoué.'
            } finally {
                this.busy = false
            }
        },
        async initTelegram() {
            if (!this.isTelegramFactor) return
            this.stopTelegramPolling()
            this.telegramStatus = 'loading'
            this.telegramTarget = ''
            const epoch = this.telegramEpoch
            try {
                const result = await this.stores.useMfaStore().reauthTelegramPoll()
                if (this.destroyed || epoch !== this.telegramEpoch) return
                await this.applyTelegram(result)
            } catch (error) {
                if (this.destroyed || epoch !== this.telegramEpoch) return
                this.telegramStatus = 'idle'
                this.localError = error?.message ?? 'La demande Telegram est indisponible.'
            }
        },
        async startTelegramReauth() {
            if (this.busy || !this.factor || !this.isTelegramFactor) return
            this.busy = true
            this.localError = ''
            this.stopTelegramPolling()
            this.telegramStatus = 'loading'
            try {
                const result = await this.stores.useMfaStore().reauthTelegramStart(this.factor.id)
                if (this.destroyed) return
                this.telegramTarget = String(result.target ?? '')
                this.telegramStatus = this.telegramTarget !== '' ? 'pending' : 'expired'
                if (this.telegramStatus === 'pending') this.scheduleTelegramPoll()
            } catch (error) {
                if (this.destroyed) return
                this.localError = error?.message ?? 'La demande Telegram a échoué.'
                this.telegramStatus = 'idle'
                if (String(this.localError).includes('déjà été validée')) {
                    this.busy = false
                    await this.initTelegram()
                    return
                }
            } finally {
                this.busy = false
            }
        },
        async pollTelegram() {
            if (this.destroyed || !this.visible || !this.isTelegramFactor) return
            const epoch = this.telegramEpoch
            try {
                const result = await this.stores.useMfaStore().reauthTelegramPoll()
                if (this.destroyed || epoch !== this.telegramEpoch) return
                await this.applyTelegram(result)
            } catch (error) {
                if (this.destroyed || epoch !== this.telegramEpoch) return
                this.localError = error?.message ?? 'La relève Telegram a échoué.'
                this.scheduleTelegramPoll(5000)
            }
        },
        scheduleTelegramPoll(delay = 2000) {
            this.clearTelegramTimer()
            if (this.destroyed || !this.visible || !this.isTelegramFactor
                || this.telegramStatus !== 'pending') return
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
        async applyTelegram(result) {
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
                this.localError = ''
                this.scheduleTelegramPoll()
                return
            }
            if (status === 'approved') {
                this.telegramStatus = 'approved'
                this.telegramTarget = ''
                this.localError = ''
                await this.completeTelegram()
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
        },
        async completeTelegram() {
            if (this.busy) return
            this.busy = true
            this.localError = ''
            this.stopTelegramPolling()
            try {
                await this.stores.useMfaStore().reauthTelegramComplete()
                if (this.destroyed) return
                this.password = ''
                this.code = ''
                this.$emit('done')
            } catch (error) {
                if (this.destroyed) return
                this.localError = error?.message ?? 'La confirmation Telegram a échoué.'
                this.telegramStatus = 'expired'
            } finally {
                this.busy = false
            }
        },
        async submit() {
            if (this.busy || this.isTelegramFactor) return
            this.busy = true
            this.localError = ''
            try {
                if (this.factorType === 'backup') {
                    await this.stores.useMfaStore().reauth('backup', { code: this.code })
                } else if (this.methods.includes('mfa')) {
                    await this.stores.useMfaStore().reauth('mfa', { factorId: this.factorId, code: this.code })
                } else {
                    await this.stores.useMfaStore().reauth('password', { password: this.password })
                }
                this.password = ''
                this.code = ''
                this.$emit('done')
            } catch (error) {
                this.localError = error?.message ?? 'La confirmation a échoué.'
            } finally {
                this.busy = false
            }
        },
        async reconnect() {
            if (this.busy) return
            this.busy = true
            this.localError = ''
            try {
                const returnPath = window.location.pathname + window.location.search
                const result = await this.stores.useMfaStore().reauthLogout(returnPath)
                window.location.assign(result.url)
            } catch (error) {
                this.localError = error?.message ?? 'La reconnexion a échoué.'
            } finally {
                this.busy = false
            }
        },
        async confirmSso(provider) {
            if (this.busy) return
            this.busy = true
            this.localError = ''
            try {
                const result = await this.stores.useMfaStore().reauthSso(
                    provider.id, window.location.pathname + window.location.search,
                )
                window.location.assign(result.url)
            } catch (error) {
                this.localError = error?.message ?? 'La confirmation SSO a échoué.'
            } finally {
                this.busy = false
            }
        },
    },
}
</script>
