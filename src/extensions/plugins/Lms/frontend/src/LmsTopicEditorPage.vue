<template>
	<LmsTopicsPage :edit-id="topicId" :new-mode="isNew" />
</template>

<script>
import LmsTopicsPage from './LmsTopicsPage.vue'

export default {
	components: { LmsTopicsPage },
	computed: {
		topicId() {
			const raw = this.$route.params.topicId
			return typeof raw === 'string' && /^\d+$/.test(raw) ? Number(raw) : null
		},
		isNew() { return this.$route.params.topicId === undefined },
	},
}
</script>
