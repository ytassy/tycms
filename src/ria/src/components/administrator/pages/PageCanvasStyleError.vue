<template>
	<div class="page-canvas-style-error" :class="{ 'page-canvas-style-error--compact': compact }" role="status">
		<strong>{{ compact ? 'Style invalide' : 'Composant non affiché : style invalide' }}</strong>
		<ul>
			<li v-for="issue in issues" :key="issue.key"><code>{{ issue.label }}</code>
				<span class="text-body-secondary">({{ issue.key }})</span> — {{ issue.message }}</li>
		</ul>
	</div>
</template>

<script>
export default {
	name: 'PageCanvasStyleError',
	props: {
		issues: { type: Array, required: true },
		compact: { type: Boolean, default: false },
	},
}
</script>
