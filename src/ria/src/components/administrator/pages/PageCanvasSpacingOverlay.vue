<template>
	<div v-if="zones.length" class="page-spacing-overlay" aria-hidden="true">
		<span v-for="zone in zones" :key="zone.key" class="page-spacing-zone"
			:class="`page-spacing-zone--${zone.kind}`" :style="zone.style" />
	</div>
</template>

<script>
import { spacingZones } from './pageCanvasSpacing.js'

export default {
	name: 'PageCanvasSpacingOverlay',
	props: { nodeStyle: { type: Object, default: () => ({}) } },
	computed: {
		zones() { return spacingZones(this.nodeStyle) },
	},
}
</script>
