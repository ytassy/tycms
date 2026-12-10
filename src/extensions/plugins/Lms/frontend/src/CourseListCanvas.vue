<script>
export default {
    props: ['item', 'node', 'context', 'viewport', 'components'],
    computed: {
        // Le canevas résume les réglages : les cours réels sont rendus sur la page publique.
        settings() {
            return this.node?.props ?? {};
        },
        summary() {
            const lines = [];

            lines.push(Array.isArray(this.settings.categoryIds) && this.settings.categoryIds.length
                ? `${this.settings.categoryIds.length} catégorie(s)`
                : 'Toutes les catégories');

            if (this.settings.includeSubCategories) lines.push('sous-catégories incluses');
            if (this.settings.featured) lines.push('en vedette seulement');
            if (this.settings.accessibleOnly) lines.push('accès autorisé seulement');

            const orderings = [this.settings.ordering1, this.settings.ordering2, this.settings.ordering3]
                .filter((value) => value);
            if (orderings.length) lines.push(`tri : ${orderings.join(' > ')}`);

            if (this.settings.showPrice) lines.push('prix');
            if (this.settings.showProgress) lines.push('progression');
            if (this.settings.showDescription) lines.push('description');

            return lines;
        },
    },
};
</script>

<template>
    <div v-visibility="true" class="lms-course-list-canvas">
        <strong>Liste des cours</strong>
        <p class="lms-course-list-canvas-settings">{{ summary.join(' · ') }}</p>
        <p class="lms-course-list-canvas-note">
            {{ settings.perPage || 12 }} cours par page. Le rendu des cours apparaît sur la page publique.
        </p>
    </div>
</template>

<style scoped>
.lms-course-list-canvas {
    padding: 1rem;
    border: 1px dashed currentColor;
    border-radius: .25rem;
}

.lms-course-list-canvas p { margin: .5rem 0 0; }

.lms-course-list-canvas-settings { font-size: .875rem; }

.lms-course-list-canvas-note { font-size: .8125rem; opacity: .75; }
</style>
