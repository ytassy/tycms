<template>
	<div v-if="editable && handles.length" class="page-spacing-handles" aria-hidden="true">
		<div v-for="handle in handles" :key="handle.key" class="page-spacing-handle"
			:class="[`page-spacing-handle--${handle.kind}`, `page-spacing-handle--${handle.side}`]"
			:style="[handle.style, previewStyle(handle)]" :title="label(handle)"
			@pointerdown.prevent.stop="start(handle, $event)" @dragstart.prevent.stop />
		<span v-if="drag" class="page-spacing-value" :style="valueStyle">{{ drag.previewValue }} px</span>
	</div>
</template>

<script>
import { spacingHandleStyles } from './pageCanvasSpacing.js'
import { spacingHandleLabel, spacingValueFromDrag } from './pageCanvasSpacingResize.js'

export default {
	name: 'PageCanvasSpacingHandles',
	props: { node: { type: Object, required: true } },
	data: () => ({ drag: null }),
	computed: {
		store() { return this.stores.useAdminPagesStore() },
		style() { return this.node.props?.common?.style ?? {} },
		effectiveStyle() {
			const preview = this.store.spacingPreview
			if (!preview || preview.nodeId !== this.node.id) return this.style
			return { ...this.style, [`${preview.kind}_${preview.side}`]: `${preview.value}px` }
		},
		editable() {
			return Boolean(this.store.showSpacing && this.store.selectedId === this.node.id
				&& this.store.current?.canEdit && this.store.current.type === 2 && !this.store.saving)
		},
		handles() { return this.editable ? spacingHandleStyles(this.effectiveStyle) : [] },
	},
	beforeUnmount() { this.cleanup() },
	methods: {
		label(handle) { return spacingHandleLabel(handle.kind, handle.side) },

		previewStyle(handle) {
			if (!this.drag || this.drag.key !== handle.key || this.drag.handle.kind === 'padding') return null
			return { transform: `translate(${this.drag.dx}px, ${this.drag.dy}px)` }
		},

		valueStyle() {
			return { left: `${this.drag.pointerX + 12}px`, top: `${this.drag.pointerY - 12}px` }
		},

		// Une valeur rem/em/% existante est convertie en pixels par le navigateur.
		currentPixels(key, element) {
			const raw = this.style[key]
			if (raw === undefined || raw === null || raw === '') return 0
			if (/^(?:0|-?[0-9]+px)$/.test(raw)) return Math.max(0, Math.round(Number.parseFloat(raw) || 0))

			const [kind, side] = key.split('_')
			const property = `${kind}${side[0].toUpperCase()}${side.slice(1)}`
			const value = Number.parseFloat(getComputedStyle(element)[property])

			return Math.max(0, Math.round(Number.isFinite(value) ? value : 0))
		},

		start(handle, event) {
			if (!this.editable || event.button !== 0) return
			const element = event.currentTarget.closest('.page-canvas-item, .page-canvas-column')
			if (!element) return

			const key = `${handle.kind}_${handle.side}`
			const startValue = this.currentPixels(key, element)
			this.store.clearSpacingPreview()
			this.drag = {
				handle, key, startX: event.clientX, startY: event.clientY,
				startValue, pointerId: event.pointerId, handleElement: event.currentTarget,
				dx: 0, dy: 0, previewValue: startValue, moved: false,
				pointerX: event.clientX, pointerY: event.clientY,
			}
			event.currentTarget.setPointerCapture?.(event.pointerId)
			this.store.startSpacingResize()
			window.addEventListener('pointermove', this.move)
			window.addEventListener('pointerup', this.end)
			window.addEventListener('pointercancel', this.end)
			window.addEventListener('blur', this.end)
			window.addEventListener('keydown', this.keydown, true)
			document.body.classList.add('page-spacing-resizing')
		},

		move(event) {
			if (!this.drag || event.pointerId !== this.drag.pointerId) return
			const value = spacingValueFromDrag({
				kind: this.drag.handle.kind, side: this.drag.handle.side,
				startValue: this.drag.startValue,
				dx: event.clientX - this.drag.startX,
				dy: event.clientY - this.drag.startY,
				step: event.shiftKey ? 10 : 1,
			})
			this.drag.dx = event.clientX - this.drag.startX
			this.drag.dy = event.clientY - this.drag.startY
			this.drag.pointerX = event.clientX
			this.drag.pointerY = event.clientY
			this.drag.previewValue = value
			this.drag.moved = this.drag.moved || value !== this.drag.startValue
			if (this.drag.handle.kind === 'padding') {
				this.store.setSpacingPreview({
					nodeId: this.node.id, kind: 'padding', side: this.drag.handle.side, value,
				})
			}
		},

		end(event) {
			if (!this.drag) return
			if (event?.pointerId !== undefined && event.pointerId !== this.drag.pointerId) return
			// Le document n'est modifié qu'au relâchement ; un blur ou un
			// pointercancel annule, Échap aussi.
			if (event?.type === 'pointerup' && this.drag.moved) {
				this.store.setNodeStyleField(this.node.id, this.drag.key, `${this.drag.previewValue}px`)
			}
			this.cleanup()
		},

		keydown(event) {
			if (event.key !== 'Escape' || !this.drag) return
			event.preventDefault()
			event.stopPropagation()
			this.cleanup()
		},

		cleanup() {
			window.removeEventListener('pointermove', this.move)
			window.removeEventListener('pointerup', this.end)
			window.removeEventListener('pointercancel', this.end)
			window.removeEventListener('blur', this.end)
			window.removeEventListener('keydown', this.keydown, true)
			if (this.drag?.handleElement?.hasPointerCapture?.(this.drag.pointerId)) {
				this.drag.handleElement.releasePointerCapture(this.drag.pointerId)
			}
			this.store.stopSpacingResize()
			this.store.clearSpacingPreview()
			this.drag = null
			document.body.classList.remove('page-spacing-resizing')
		},
	},
}
</script>
