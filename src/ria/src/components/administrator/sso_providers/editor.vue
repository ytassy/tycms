<template>
	<section class="sso-provider-editor">
		<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
			<button type="button" class="btn btn-outline-secondary btn-sm esc" :disabled="saving" @click="requestClose">
				<i class="fa-solid fa-arrow-left-long" aria-hidden="true"></i> Retour
			</button>
			<h2 class="h4 mb-0">{{ providerId === null ? 'Ajouter un fournisseur SSO' : 'Modifier un fournisseur SSO' }}</h2>
		</div>

		<p class="text-body-secondary">Le fournisseur appartient à un espace. Chaque espace choisit ensuite les fournisseurs proposés et l’ordre de leurs boutons dans son propre éditeur.</p>

		<div v-if="error" class="alert alert-warning" role="alert">{{ error }}</div>

		<div v-if="loading" class="py-5 text-center"><spinner /></div>

		<form v-else-if="formDefinition" id="sso-provider-editor-form" @submit.prevent="submit">
			<form_renderer v-model="draft" :definition="formDefinition" :errors="fieldErrors" :class="{ 'pe-none opacity-50': saving }">
				<template #section-footer="{ section }">
					<div v-if="section.id === 'general'" class="alert alert-info mt-3 mb-0">
						<strong>Disponibilité :</strong> la connexion OIDC fonctionne avec Google ou le pilote générique configuré. OAuth 2.0 permet les autorisations individuelles depuis la section « Mes intégrations » du composant Mon compte.
					</div>
					<div v-if="section.id === 'configuration'" class="alert alert-light border mt-3 mb-0">
						<strong>Adresse de callback :</strong> déclarez l’adresse exacte <code>https://votre-domaine/sso/callback</code> pour OIDC, ou <code>https://votre-domaine/integrations/oauth/callback</code> pour OAuth 2.0.
					</div>
					<details v-if="section.id === 'configuration'" class="card mt-3">
						<summary class="card-header cursor-pointer">Exemple de configuration et mapping</summary>
						<div class="card-body">
							<select v-if="draft.protocol === 'oidc'" v-model="oidcExample" class="form-select form-select-sm mb-2" aria-label="Exemple OIDC"><option value="google">Google</option><option value="generic">Générique</option></select>
							<p class="text-body-secondary small">Remplacez les valeurs d’exemple par celles de votre fournisseur. Le secret se saisit dans l’onglet dédié, jamais dans ce JSON.</p>
							<p class="fw-semibold mb-1">Configuration</p>
							<pre class="bg-body-tertiary border rounded p-2 overflow-auto"><code>{{ currentExample.config }}</code></pre>
							<p class="fw-semibold mb-1">Mapping</p>
							<pre class="bg-body-tertiary border rounded p-2 overflow-auto mb-2"><code>{{ currentExample.mapping }}</code></pre>
							<button v-if="providerId === null" type="button" class="btn btn-outline-secondary btn-sm" :disabled="saving" @click="insertExample">Insérer cet exemple dans les champs</button>
						</div>
					</details>
					<div v-if="section.id === 'secret'" class="alert alert-secondary mt-3 mb-0">
						<strong>Secret :</strong> {{ hasSecret ? 'un secret est déjà enregistré. Sa valeur ne peut pas être relue.' : 'aucun secret n’est enregistré.' }} <template v-if="providerId !== null">Pour le remplacer, choisissez « Remplacer » puis saisissez le nouveau secret. Pour le conserver, laissez « Conserver » sélectionné.</template><template v-else>Vous pouvez le saisir maintenant ou enregistrer ce fournisseur comme brouillon désactivé.</template>
					</div>
				</template>
			</form_renderer>

			<div class="d-flex align-items-center justify-content-between gap-2">
				<button v-if="providerId !== null" type="button" class="btn btn-outline-danger" :disabled="saving" @click="$emit('delete')">Supprimer</button>
				<button type="submit" class="btn btn-primary ctrl-s ms-auto" :disabled="saving || loading || !formDefinition">
					<span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />Enregistrer
				</button>
			</div>
		</form>
	</section>
</template>

<script>
const GOOGLE_EXAMPLE = {
	config: JSON.stringify({
		driver: 'google',
		client_id: 'votre-client-id.apps.googleusercontent.com',
		redirect_uris: ['https://votre-domaine/sso/callback'],
	}, null, 2),
	mapping: JSON.stringify({
		subject: 'claims.sub',
		email: 'claims.email',
		email_verified: 'claims.email_verified',
		first_name: 'claims.given_name',
		last_name: 'claims.family_name',
	}, null, 2),
}

const GENERIC_OIDC_EXAMPLE = {
	config: JSON.stringify({
		driver: 'generic', client_id: 'votre-client-id',
		authorization_endpoint: 'https://identite.example/authorize',
		token_endpoint: 'https://identite.example/token',
		issuer: 'https://identite.example', jwks_uri: 'https://identite.example/jwks',
		redirect_uris: ['https://votre-domaine/sso/callback'], scopes: ['openid', 'profile', 'email'],
	}, null, 2),
	mapping: GOOGLE_EXAMPLE.mapping,
}

const OAUTH2_EXAMPLE = {
	config: JSON.stringify({
		driver: 'generic',
		client_id: 'votre-client-id',
		authorization_endpoint: 'https://fournisseur.example/authorize',
		token_endpoint: 'https://fournisseur.example/token',
		redirect_uris: ['https://votre-domaine/integrations/oauth/callback'],
		scopes: ['read'],
	}, null, 2),
	mapping: '{}',
}

export default {
	props: {
		providerId: { type: Number, default: null },
		saving: { type: Boolean, default: false },
	},
	emits: ['close', 'save', 'delete'],

	data() {
		return {
			formDefinition: null, draft: {}, hasSecret: false, fieldErrors: {},
			loading: false, error: '', requestId: 0, oidcExample: 'google', initialSignature: '',
		}
	},

	computed: {
		currentExample() {
			return this.draft.protocol === 'oauth2'
				? OAUTH2_EXAMPLE
				: (this.oidcExample === 'generic' ? GENERIC_OIDC_EXAMPLE : GOOGLE_EXAMPLE)
		},
		hasUnsavedChanges() {
			return this.initialSignature !== '' && JSON.stringify(this.draft) !== this.initialSignature
		},
	},

	async mounted() {
		await this.loadForm()
	},

	methods: {
		async loadForm() {
			const requestId = ++this.requestId
			this.error = ''
			this.fieldErrors = {}
			this.loading = true
			this.formDefinition = null
			this.draft = {}
			this.hasSecret = false
			this.initialSignature = ''

			try {
				const response = await this.api.get('/administrator/api/sso-providers/form', { providerId: this.providerId })
				if (requestId !== this.requestId) return

				this.formDefinition = response.form
				this.draft = JSON.parse(JSON.stringify(response.form?.initialValues ?? {}))
				this.hasSecret = response.hasSecret === true

				// Retenir l'état affiché : le moteur de formulaire peut compléter des valeurs par défaut.
				await this.$nextTick()
				if (requestId === this.requestId) this.initialSignature = JSON.stringify(this.draft)
			} catch (_) {
				if (requestId === this.requestId) this.error = 'Impossible de charger le formulaire du fournisseur.'
			} finally {
				if (requestId === this.requestId) this.loading = false
			}
		},

		async insertExample() {
			if ((this.draft.config_json !== '{}' || this.draft.mapping_json !== '{}')
				&& !await this.askYesNoAsync('Remplacer les deux JSON actuellement saisis par cet exemple ?')) return

			this.draft = {
				...this.draft,
				config_json: this.currentExample.config,
				mapping_json: this.currentExample.mapping,
			}
		},

		submit() {
			if (this.saving || this.loading || !this.formDefinition) return

			// La configuration et le mapping restent des objets JSON, jamais du texte libre.
			this.fieldErrors = {}
			for (const name of ['config_json', 'mapping_json']) {
				try {
					const value = JSON.parse(this.draft[name])
					if (!value || Array.isArray(value) || typeof value !== 'object') throw new Error('object required')
				} catch {
					this.fieldErrors[name] = ['Saisissez un objet JSON valide.']
				}
			}
			if (Object.keys(this.fieldErrors).length) return

			this.$emit('save', { ...this.draft })
		},

		requestClose() {
			if (this.saving) return

			this.$emit('close')
		},

		async canLeave() {
			// Appelé par le garde de navigation de la page SSO.
			if (this.saving || !this.hasUnsavedChanges) return true

			return await this.askYesNoAsync('Abandonner les modifications non enregistrées ?')
		},
	},
}
</script>

<style scoped>
/* Garder des champs lisibles sur les grands écrans, comme les autres formulaires. */
.sso-provider-editor {
	max-width: 800px;
}
</style>
