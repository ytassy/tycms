<template>
	<LmsCatalogue section="categories" :edit-id="categoryId" :new-mode="isNew" />
</template>

<script>
import LmsCatalogue from './LmsCatalogue.vue'

export default {
	components: { LmsCatalogue },
	computed: {
		categoryId() {
			const raw = this.$route.params.categoryId
			return typeof raw === 'string' && /^\d+$/.test(raw) ? Number(raw) : null
		},
		isNew() { return this.$route.params.categoryId === undefined },
	},
}
</script>
