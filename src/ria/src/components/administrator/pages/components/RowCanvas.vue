<template>
	<!-- Même gouttière Bootstrap que le `<div class="row">` du rendu serveur. -->
	<div class="row page-canvas-row">
		<div v-for="zone in item.zones.columns" v-show="isVisible(zone)" :key="zone.id" class="page-canvas-column-wrap" :style="columnStyle(zone)">
			<slot name="zone" :zone="zone" />
		</div>
	</div>
</template>
<script>
import { columnSizeAtViewport } from '../pagePreviewViewports.js'
import { visibleInCanvas } from '../pageVisibility.js'
export default {
	props: { node: Object, context: Object, components: Array, viewport: String, item: { type: Object, required: true } },
	computed: { store() { return this.stores.useAdminPagesStore() } },
	methods: {
		columnStyle(zone) { return { width: `${columnSizeAtViewport(zone.sizes, this.viewport) / 12 * 100}%` } },
		isVisible(zone) { return visibleInCanvas(zone, this.store.previewLocale, this.viewport, this.store.applyConditions) },
	},
}
</script>
