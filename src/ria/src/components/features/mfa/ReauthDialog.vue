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

            <div v-if="methods.includes('backup') && !backup" class="mb-2">
                <button type="button" class="btn btn-link px-0" :disabled="busy" @click="useBackup">
                    Utiliser un code de secours
                </button>
            </div>

            <div v-if="methods.includes('mfa') || methods.includes('backup')" class="mb-3">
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
            <button v-if="methods.includes('mfa') || methods.includes('password') || methods.includes('backup')"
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
        }
    },
    computed: {
        factor() { return (this.status?.factors ?? []).find(item => item.id === this.factorId) ?? null },
        factorType() { return this.factor?.type ?? (this.backup ? 'backup' : '') },
        needsSend() { return ['sms', 'email'].includes(this.factorType) },
    },
    methods: {
        close() { if (!this.busy) this.$emit('close') },
        resetFactor() {
            this.sent = false
            this.destination = ''
            this.code = ''
            this.backup = false
        },
        useBackup() {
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
        async submit() {
            if (this.busy) return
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
