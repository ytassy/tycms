<template>
    <div>
        <h3 class="page-panel-heading">Présentation</h3>
        <label class="page-field d-flex gap-2 align-items-center">
            <input v-model="node.props.readonly" type="checkbox" class="form-check-input" :disabled="disabled">
            Lecture seule
        </label>

        <h3 class="page-panel-heading">Sections visibles</h3>
        <label v-for="section in sections" :key="section.key" class="page-field d-flex gap-2 align-items-center">
            <input v-model="node.props[section.key]" type="checkbox" class="form-check-input" :disabled="disabled || node.props.readonly">
            {{ section.label }}
        </label>
        <p class="small text-muted mb-0">
            Les moyens réellement proposés dépendent des réglages de l’espace principal et de la configuration ROOT des transports SMS, e-mail et Telegram.
        </p>
    </div>
</template>

<script>
export default {
    props: {
        selected: { type: Object, required: true },
        node: { type: Object, required: true },
        context: { type: Object, required: true },
    },
    data: () => ({
        sections: [
            { key: 'show_totp', label: 'Applications d’authentification (TOTP)' },
            { key: 'show_sms', label: 'Numéros SMS' },
            { key: 'show_email', label: 'Code par e-mail' },
            { key: 'show_telegram', label: 'Telegram' },
            { key: 'show_backup_codes', label: 'Codes de secours' },
        ],
    }),
    computed: {
        disabled() { return this.context.readonly === true },
    },
}
</script>
