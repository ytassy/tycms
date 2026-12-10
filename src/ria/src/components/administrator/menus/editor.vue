<template>
	<section class="menu-editor">
		<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
			<button type="button" class="btn btn-outline-secondary btn-sm esc" :disabled="saving" @click="requestClose">
				<i class="fa-solid fa-arrow-left-long" aria-hidden="true"></i> Retour
			</button>
			<h2 class="h4 mb-0">{{ menuId === null ? 'Ajouter un menu' : 'Modifier un menu' }}</h2>
		</div>

		<div v-if="error" class="alert alert-warning" role="alert">{{ error }}</div>

		<div v-if="loading" class="py-5 text-center"><spinner /></div>

		<form v-else-if="formDefinition" id="menu-editor-form" @submit.prevent="submit">
			<form_renderer
				v-model="draft"
				:definition="formDefinition"
				:errors="fieldErrors"
				:class="{ 'pe-none opacity-50': saving }"
			/>

			<div class="d-flex gap-2">
				<button type="submit" class="btn btn-primary ctrl-s" :disabled="saving || loading || !formDefinition">
					<span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
					Enregistrer
				</button>
			</div>
		</form>
	</section>
</template>

<script>

function cloneJson(value) {
	return value === undefined ? undefined : JSON.parse(JSON.stringify(value))
}

export default {
	props: {
		menuId: { type: Number, default: null },
		saving: { type: Boolean, default: false },
	},
	emits: ['close', 'save'],

	data() {
		return {
			draft: {},
			formDefinition: null,
			fieldErrors: {},
			loading: false,
			error: '',
			requestId: 0,
			initialSignature: '',
		}
	},

	async mounted() {
		await this.loadForm()
	},

	computed: {
		hasUnsavedChanges() {
			return this.initialSignature !== '' && this.signature() !== this.initialSignature
		},
	},

	methods: {
		signature() {
			return JSON.stringify(this.draft)
		},

		async loadForm() {
			const requestId = ++this.requestId
			this.error = ''
			this.fieldErrors = {}
			this.loading = true
			this.formDefinition = null
			this.draft = {}
			this.initialSignature = ''

			try {
				const response = await this.api.get('/administrator/api/menus/form', {
					menuId: this.menuId,
				})
				if (requestId !== this.requestId) return

				this.formDefinition = response.form ?? null
				this.draft = cloneJson(this.formDefinition?.initialValues ?? {})

				// Retenir l'état affiché : le moteur de formulaire peut compléter des valeurs par défaut.
				await this.$nextTick()
				if (requestId === this.requestId) this.initialSignature = this.signature()
			} catch (_) {
				if (requestId === this.requestId) this.error = 'Impossible de charger le formulaire du menu.'
			} finally {
				if (requestId === this.requestId) this.loading = false
			}
		},

		submit() {
			if (this.saving || this.loading || !this.formDefinition) return

			this.fieldErrors = {}
			const values = {}
			for (const field of this.formDefinition.sections?.flatMap((section) => section.fields ?? []) ?? []) {
				if (!field.name || field.submittable === false || !Object.prototype.hasOwnProperty.call(this.draft, field.name)) continue
				values[field.name] = this.draft[field.name]
			}

			this.$emit('save', values)
		},

		requestClose() {
			if (this.saving) return

			this.$emit('close')
		},

		async canLeave() {
			// Appelé par le garde de navigation de la page Menus.
			if (this.saving || !this.hasUnsavedChanges) return true

			return await this.askYesNoAsync('Abandonner les modifications non enregistrées du menu ?')
		},
	},
}
</script>

<style scoped>
/* Garder des champs lisibles sur les grands écrans, comme l'ancien formulaire modal. */
.menu-editor {
	max-width: 800px;
}
</style>
