<script>
// Impression navigateur de la page leçon : aucune dépendance serveur.
export default {
    props: ['target'],
    methods: {
        print() {
            window.print()
        },
    },
}
</script>

<template>
    <button type="button" class="btn btn-sm btn-outline-secondary" @click="print">Imprimer</button>
</template>
