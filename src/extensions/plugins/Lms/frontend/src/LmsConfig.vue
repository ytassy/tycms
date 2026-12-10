<template>
	<form v-if="definition" @submit.prevent="submit">
		<div class="alert alert-info" role="status">
			<strong>Configuration LMS.</strong>
			<p class="mb-0">
				Les réglages réels seront ajoutés avec les composants du catalogue et des leçons.
				Cette page porte aussi l’aide d’accès à l’interface LMS.
			</p>
		</div>

		<div class="alert alert-warning">
			<strong>Accès à l’interface LMS</strong>
			<p class="mb-1">
				Les pages LMS sont intégrées au shell d’administration. Elles apparaissent dans la
				section <strong>LMS</strong> de la barre latérale pour les profils qui possèdent la
				permission <code>plg_lms__VIEW</code>.
			</p>
			<p class="mb-0">
				Aucun type de menu public n’est nécessaire. L’affichage est filtré par permission et
				par extension chargée ; les contrôleurs LMS refont toujours le contrôle serveur.
			</p>
		</div>

		<form_renderer
			:key="`${extension.name}:${space?.id ?? ''}`"
			v-model="draft"
			:definition="definition"
			:context="{ spaceId: space?.id ?? null }"
			:errors="errors"
		/>

		<div class="card mt-3">
			<div class="card-body">
				<h3 class="h5">Réglages à venir</h3>
				<p class="mb-0 text-body-secondary">
					Les réglages du catalogue et des leçons seront ajoutés avec les composants qui les utilisent.
					Aucun paramètre provisoire n’est enregistré pour l’instant.
				</p>
			</div>
		</div>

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
export default {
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
	},

	methods: {
		async submit() {
			if (this.saving || !this.space) return

			try {
				await this.save(this.draft)
			} catch {
				// Le store du Core affiche le message ; le brouillon reste en place.
			}
		},
	},
}
</script>
