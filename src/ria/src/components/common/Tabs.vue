<template>
	<div class="tylms-tabs">
		<div class="tylms-tabs-nav nav nav-tabs">
			<button
				v-for="(label, index) in state.labels"
				:key="`${label}-${index}`"
				type="button"
				:class="['nav-link', { active: state.activeIndex === index }]"
				@click="state.activeIndex = index"
			>
				<i v-if="label.icon != ''" :class="label.icon"></i>
				{{ label.label }}
			</button>
		</div>
		<div class="tylms-tab-content pt-3"><slot /></div>
	</div>
</template>

<script>
import { tabsKey } from './tabsContext'

export default {
	props: {
		defaultIndex: { type: Number, default: 0 },
		// Optionnel : permet de piloter l'onglet actif depuis le parent.
		modelValue: { type: Number, default: null },
	},

	emits: ['update:modelValue'],

	data() {
		return {
			state: {
				activeIndex: this.modelValue ?? this.defaultIndex,
				labels: [],
			},
		}
	},

	watch: {
		modelValue(value) {
			if (!Number.isInteger(value) || value === this.state.activeIndex) return
			this.state.activeIndex = value
		},
		'state.activeIndex'(value) {
			if (this.modelValue !== null && value === this.modelValue) return
			this.$emit('update:modelValue', value)
		},
	},

	provide() {
		return { [tabsKey]: this.state }
	},
}
</script>

<style scoped>
/* Style par défaut des onglets : trait de l'onglet actif plutôt qu'un cadre
   complet. Les tokens --tylms-tabs-* sont surchargeables par la template ou un
   écran sans modifier ce composant. */
.tylms-tabs {
	--tylms-tabs-gap: 0.25rem;
	--tylms-tabs-border-color: var(--bs-border-color);
	--tylms-tabs-border-width: 2px;
	--tylms-tabs-color: var(--bs-secondary-color);
	--tylms-tabs-hover-color: var(--bs-emphasis-color);
	--tylms-tabs-active-color: var(--bs-primary);
	--tylms-tabs-content-padding-top: 1rem;
}

.tylms-tabs .tylms-tabs-nav {
	gap: var(--tylms-tabs-gap);
	border-bottom: 1px solid var(--tylms-tabs-border-color);
}

.tylms-tabs .nav-link {
	margin-bottom: -1px;
	border: 0;
	border-bottom: var(--tylms-tabs-border-width) solid transparent;
	border-radius: 0;
	color: var(--tylms-tabs-color);
	background-color: transparent;
	font-weight: 500;
}

.tylms-tabs .nav-link:hover,
.tylms-tabs .nav-link:focus-visible {
	color: var(--tylms-tabs-hover-color);
	border-bottom-color: var(--tylms-tabs-border-color);
	background-color: transparent;
}

.tylms-tabs .nav-link.active {
	color: var(--tylms-tabs-active-color);
	border-bottom-color: var(--tylms-tabs-active-color);
	background-color: transparent;
}

.tylms-tabs .tylms-tab-content {
	padding-top: var(--tylms-tabs-content-padding-top);
}
</style>
