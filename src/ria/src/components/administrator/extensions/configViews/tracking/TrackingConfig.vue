<template>
	<form v-if="definition" @submit.prevent="submit">
		<form_renderer
			:key="`${extension.name}:${space?.id ?? ''}`"
			v-model="draft"
			:definition="definition"
			:context="{ spaceId: space?.id ?? null }"
			:errors="errors"
		>
			<template #section-footer="{ section }">
				<MaxMindPanel
					v-if="section.id === 'maxmind' && canManageMaxMind"
					:space-id="space.id"
					:draft-params="draft"
					:saving="saving"
					:save="save"
				/>
			</template>
		</form_renderer>

		<div class="d-flex align-items-center gap-3 mt-4">
			<button type="submit" class="btn btn-primary ctrl-s" :disabled="saving || !space">
				<span v-if="saving" class="spinner-border spinner-border-sm me-2" aria-hidden="true" />
				Enregistrer
			</button>
		</div>
	</form>

	<div v-else class="alert alert-secondary mb-0">
		Cette extension ne déclare pas de formulaire de configuration.
	</div>
</template>

<script>
import MaxMindPanel from './MaxMindPanel.vue'

/**
 * Configuration du suivi d'audience.
 *
 * Le formulaire générique porte tous les réglages. Le panneau MaxMind est
 * ajouté ici, à sa place : il n'appartient pas à la future extension de
 * visualisation. Sa section est déjà retirée par le Core pour les comptes et
 * les Spaces qui n'ont pas le droit de gérer la clé d'installation.
 */
export default {
	components: { MaxMindPanel },
	props: {
		extension: { type: Object, required: true },
		spaces: { type: Array, default: () => [] },
		space: { type: Object, default: null },
		definition: { type: Object, default: null },
		params: { type: Object, required: true },
		errors: { type: Object, default: () => ({}) },
		saving: { type: Boolean, default: false },
		save: { type: Function, required: true },
	},

	computed: {
		draft: {
			get() { return this.params },
			set(value) { this.$emit('update:params', value) },
		},

		canManageMaxMind() {
			return this.space !== null
				&& this.space.id === 1
				&& (this.definition?.sections ?? []).some(section => section.id === 'maxmind')
		},
	},

	methods: {
		async submit() {
			if (this.saving || !this.space) return

			try {
				await this.save(this.draft)
			} catch {
				// Le store conserve le message ; le brouillon reste affiché.
			}
		},
	},
}
</script>
