<template>
	<component :is="level" v-if="type === 'form.static.heading'" class="user-form-heading">{{ content }}</component>
	<p v-else-if="type === 'form.static.text'" class="user-form-text">{{ content }}</p>
	<hr v-else-if="type === 'form.static.separator'" :class="separatorClass">
</template>

<script>
export default {
	props: {
		question: { type: Object, required: true },
	},
	computed: {
		type() { return this.question.type },
		content() { return this.question.content ?? '' },
		level() {
			const level = this.question.config?.level
			return ['h2', 'h3', 'h4'].includes(level) ? level : 'h2'
		},
		separatorClass() {
			const margin = { small: 'my-2', medium: 'my-4', large: 'my-5' }[this.question.config?.spacing]
			return margin ?? 'my-4'
		},
	},
}
</script>

<style scoped>
.user-form-text { white-space: pre-line; }
</style>
