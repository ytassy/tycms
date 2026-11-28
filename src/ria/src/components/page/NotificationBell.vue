<template>
    <notification-bell :icon="icon" :preferences-url="preferencesUrl" />
</template>

<script>
import NotificationBell from '../features/notifications/NotificationBell.vue'

/**
 * Point d'entrée public de la cloche.
 *
 * La template monte ce composant dans l'en-tête avec le registre public
 * `data-page-vue`, hors de toute racine applicative Vue.
 */
export default {
    components: { NotificationBell },
    props: {
        icon: { type: String, default: 'fa-solid fa-bell' },
        preferencesUrl: { type: String, default: '' },
    },
}
</script>
