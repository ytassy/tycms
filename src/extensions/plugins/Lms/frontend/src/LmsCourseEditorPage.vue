<template>
	<LmsCatalogue section="courses" :edit-id="courseId" :new-mode="isNew" />
</template>

<script>
import LmsCatalogue from './LmsCatalogue.vue'

export default {
	components: { LmsCatalogue },
	computed: {
		courseId() {
			const raw = this.$route.params.courseId
			return typeof raw === 'string' && /^\d+$/.test(raw) ? Number(raw) : null
		},
		isNew() { return this.$route.params.courseId === undefined },
	},
}
</script>
