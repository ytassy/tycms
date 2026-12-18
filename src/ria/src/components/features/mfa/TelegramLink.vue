<template>
    <div class="telegram-link">
        <p class="small text-body-secondary">
            Ouvrez Telegram avec le bouton ci-dessous, ou envoyez la commande au bot
            <strong>@{{ botUsername }}</strong>.
        </p>

        <div class="d-grid gap-2 mb-3">
            <a :href="link" class="btn btn-primary" target="_blank" rel="noopener noreferrer">
                Ouvrir Telegram
            </a>
        </div>

        <div class="mb-3">
            <label class="form-label small" for="mfa-telegram-command">Commande manuelle</label>
            <div class="input-group">
                <input id="mfa-telegram-command" class="form-control font-monospace" :value="command" readonly
                    @focus="$event.target.select()">
                <button type="button" class="btn btn-outline-secondary" @click="copy">Copier</button>
            </div>
        </div>

        <p class="small text-body-secondary mb-0">
            Ce lien est à usage unique et expire rapidement.
        </p>
    </div>
</template>

<script>
export default {
    props: {
        link: { type: String, required: true },
        command: { type: String, required: true },
        botUsername: { type: String, default: '' },
    },
    methods: {
        copy() {
            navigator.clipboard?.writeText(this.command).catch(() => {})
        },
    },
}
</script>
