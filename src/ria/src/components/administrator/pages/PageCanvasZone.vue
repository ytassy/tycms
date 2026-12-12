<template>
	<div v-if="isVisible(zone)" class="page-canvas-column" :data-page-node="zone.id"
		:class="{ 'page-canvas-node--hidden': isNodeHidden(zone), 'page-canvas-column--selected': store.selectedId === zone.id, 'page-canvas-node--link-color': hasLinkColor(zone.props?.common) }"
		:style="canvasStyle(zone.props?.common)" :draggable="store.current.canEdit && !store.spacingResizing"
		@click.stop="store.selectNode(zone.id)" @contextmenu.stop="contextMenu"
		@dragstart.stop="startDrag" @dragend.stop="store.endDrag()">
		<span class="page-canvas-badge">{{ label }}</span>
		<PageCanvasStyleError v-if="styleIssues.length" :issues="styleIssues" compact />
		<PageCanvasItems :items="zone.items" :parent-id="zone.id" :viewport="viewport" />
		<PageCanvasSpacingOverlay v-if="store.spacingVisible && !styleIssues.length" :node-style="zone.props?.common?.style ?? {}" :node-id="zone.id" />
		<PageCanvasSpacingHandles v-if="store.spacingVisible && store.selectedId === zone.id && !styleIssues.length" :node="zone" />
	</div>
</template>
<script>
import { defineAsyncComponent } from 'vue'
import PageCanvasSpacingHandles from './PageCanvasSpacingHandles.vue'
import PageCanvasSpacingOverlay from './PageCanvasSpacingOverlay.vue'
import PageCanvasStyleError from './PageCanvasStyleError.vue'
import { findNode, zoneDefinition } from './pageEditorModel.js'
import { canvasStyle, commonStyleIssues, hasLinkColor } from './pageCommonStyle.js'
import { isNodeHidden, visibleInCanvas } from './pageVisibility.js'
export default {
	components: { PageCanvasItems: defineAsyncComponent(() => import('./PageCanvasItems.vue')), PageCanvasSpacingHandles, PageCanvasSpacingOverlay, PageCanvasStyleError },
	inject: { openPageContextMenu: { default: null } },
	props: { zone: { type: Object, required: true }, viewport: { type: String, required: true } },
	computed: {
        store() { return this.stores.useAdminPagesStore() },
        label() { return zoneDefinition(this.store.current.data, findNode(this.store.current.data, this.zone.id))?.label ?? 'Section' },
        styleIssues() { return commonStyleIssues(this.zone.props?.common) },
    },
	methods: {
		canvasStyle, hasLinkColor, isNodeHidden,
		isVisible(node) { return visibleInCanvas(node, this.store.previewLocale, this.viewport, this.store.applyConditions) },
		contextMenu(event) {
			if (!this.store.current.canEdit) return
			event.preventDefault()
			this.openPageContextMenu?.(event, this.zone.id)
		},
		startDrag(event) {
			if (!this.store.current.canEdit || this.store.spacingResizing) { event.preventDefault(); return }
			this.store.beginDrag({ kind: 'node', id: this.zone.id })
			event.dataTransfer.effectAllowed = 'move'
			event.dataTransfer.setData('text/plain', this.zone.id)
		},
	},
}
</script>
