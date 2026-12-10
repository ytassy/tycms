<template>
	<LmsLessonEditor :lesson-id="lessonId" @close="backToList" />
</template>

<script>
import LmsLessonEditor from './LmsLessonEditor.vue'

export default {
	components: { LmsLessonEditor },
	computed: {
		lessonId() {
			const raw = this.$route.params.lessonId
			return typeof raw === 'string' && /^\d+$/.test(raw) ? Number(raw) : null
		},
	},
	methods: {
		backToList() { this.$router.push('/lms/lessons') },
	},
}
</script>
