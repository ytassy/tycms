<template>
    <div class="mfa-qr">
        <img v-if="src" :src="src" :alt="label" class="mfa-qr-image" width="220" height="220">
        <p v-else class="small text-body-secondary mb-0">QR code indisponible. Saisissez le secret manuel ci-dessous.</p>
    </div>
</template>

<script>
import qrcode from 'qrcode-generator'

/** QR local : aucune image ni service distant, aucun secret dans une URL. */
export default {
    props: {
        value: { type: String, required: true },
        label: { type: String, default: 'QR code de configuration' },
    },
    data: () => ({ src: '' }),
    mounted() { this.render() },
    watch: {
        value() { this.render() },
    },
    methods: {
        render() {
            if (!this.value) { this.src = ''; return }
            try {
                const qr = qrcode(0, 'M')
                qr.addData(this.value)
                qr.make()
                this.src = qr.createDataURL(4, 2)
            } catch (error) {
                // Une erreur de rendu ne doit jamais exposer le secret.
                this.src = ''
                console.error('QR code MFA invalide', error)
            }
        },
    },
}
</script>

<style scoped>
.mfa-qr { display: flex; justify-content: center; }
.mfa-qr-image { width: 220px; height: 220px; max-width: 100%; image-rendering: pixelated; background: #fff; padding: 4px; }
</style>
