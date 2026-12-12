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
	props: {
		nodeStyle: { type: Object, default: () => ({}) },
		nodeId: { type: String, default: '' },
	},
	computed: {
		store() { return this.stores.useAdminPagesStore() },
		effectiveStyle() {
			const preview = this.store.spacingPreview
			if (!preview || preview.nodeId !== this.nodeId) return this.nodeStyle
			return { ...this.nodeStyle, [`${preview.kind}_${preview.side}`]: `${preview.value}px` }
		},
		zones() { return spacingZones(this.effectiveStyle) },
	},
}
</script>
