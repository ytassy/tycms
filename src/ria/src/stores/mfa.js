import { defineStore } from 'pinia'

/** État MFA du propriétaire et actions de la page /mfa. */
export const useMfaStore = {
    get(vueApp, application) {
        return defineStore('mfa', {
            state: () => ({ state: null, challenge: null }),
            actions: {
                async load() {
                    this.state = await application.api.get('/account/api/mfa')
                    return this.state
                },
                start(method, phone = '', label = '') {
                    return application.api.post('/account/api/mfa/start', { method, phone, label })
                },
                confirm(method, code, label = '') {
                    return application.api.post('/account/api/mfa/confirm', { method, code, label })
                },
                async remove(factorId) {
                    this.state = await application.api.post('/account/api/mfa/remove', { factorId })
                    return this.state
                },
                backupCodes() {
                    return application.api.post('/account/api/mfa/backup-codes')
                },
                reauth(method, payload = {}) {
                    return application.api.post('/account/api/reauth', { method, ...payload })
                },
                reauthSend(factorId) {
                    return application.api.post('/account/api/reauth/send', { factorId })
                },
                reauthSso(providerId, returnPath) {
                    return application.api.post('/account/api/reauth/sso', { providerId, returnPath })
                },
                reauthLogout(returnPath) {
                    return application.api.post('/account/api/reauth/logout', { returnPath })
                },
                cancelEmailChange() {
                    return application.api.post('/account/api/email/cancel')
                },
            },
        })
    },
}

/** Actions de la page publique de vérification. */
export const useMfaChallengeStore = {
    get(vueApp, application) {
        return defineStore('mfa_challenge', {
            actions: {
                verify(method, factorId, code) {
                    return application.api.post('/auth/api/mfa/verify', { method, factorId, code })
                },
                send(method, factorId) {
                    return application.api.post('/auth/api/mfa/send', { method, factorId })
                },
                enrollStart(method, phone = '', label = '') {
                    return application.api.post('/auth/api/mfa/enroll/start', { method, phone, label })
                },
                enrollConfirm(method, code, label = '') {
                    return application.api.post('/auth/api/mfa/enroll/confirm', { method, code, label })
                },
                cancel() {
                    return application.api.post('/auth/api/mfa/cancel')
                },
            },
        })
    },
}
