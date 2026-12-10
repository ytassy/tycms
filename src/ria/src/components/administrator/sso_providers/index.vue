<template>
	<div class="sso-page">
		<div v-if="loading" class="py-4 text-center"><spinner /></div>

		<div v-else-if="error" class="alert alert-warning" role="alert">
			<span>{{ error }}</span>
			<button type="button" class="btn btn-outline-secondary btn-sm ms-2" @click="loadProviders">Réessayer</button>
		</div>

		<!-- Édition d'un fournisseur, en pleine page -->
		<SsoProviderEditor
			v-else-if="isProviderEditor && canOpenEditor"
			ref="providerEditor"
			:key="routeProviderId ?? 'new'"
			:provider-id="routeProviderId"
			:saving="saving"
			@close="backToProviderList"
			@save="saveProvider"
			@delete="deleteProvider"
		/>

		<!-- Liste des fournisseurs -->
		<template v-else-if="isProviderList">
			<div class="d-flex align-items-center justify-content-between gap-3 mb-3">
				<button type="button" class="btn btn-primary btn-sm" :disabled="loading || saving" @click="openCreate">
					<i class="fa-solid fa-plus" aria-hidden="true" /> Ajouter un fournisseur
				</button>
			</div>
			<p class="text-body-secondary">Créez ici les paramètres d’un fournisseur. Pour afficher son bouton de connexion, sélectionnez ensuite ce fournisseur dans l’éditeur de l’espace concerné. Un fournisseur d’un espace parent peut aussi être choisi par ses descendants.</p>
			<div class="row g-2 mb-3">
				<div class="col-sm-6 col-lg-4">
					<label class="form-label" for="sso-space-filter">Espace propriétaire</label>
					<select id="sso-space-filter" v-model="spaceFilter" class="form-select form-select-sm">
						<option value="">Tous les espaces</option>
						<option v-for="space in spaces" :key="space.id" :value="String(space.id)">{{ space.title }}</option>
					</select>
				</div>
				<div class="col-sm-6 col-lg-3">
					<label class="form-label" for="sso-protocol-filter">Protocole</label>
					<select id="sso-protocol-filter" v-model="protocolFilter" class="form-select form-select-sm">
						<option value="">Tous les protocoles</option>
						<option value="oidc">OpenID Connect</option>
						<option value="oauth2">OAuth 2.0</option>
					</select>
				</div>
				<div class="col-sm-6 col-lg-3">
					<label class="form-label" for="sso-status-filter">État</label>
					<select id="sso-status-filter" v-model="statusFilter" class="form-select form-select-sm">
						<option value="">Tous les états</option>
						<option value="enabled">Activés</option>
						<option value="disabled">Désactivés</option>
						<option value="configured">Connexion configurée</option>
						<option value="unavailable">Connexion indisponible</option>
					</select>
				</div>
			</div>
			<data-table
				:fields="fields"
				:items="filteredProviders"
				:pagination-enabled="true"
				:row-hover="true"
				:clickable-row="true"
				:auto-scroll-enabled="true"
				default-sort-key="name"
				@click:row="openProvider"
			>
				<template #cell_protocol="{ item }">{{ item.protocol.toUpperCase() }}</template>
				<template #cell_enabled="{ item }"><span :class="['badge', item.enabled ? 'text-bg-success' : 'text-bg-secondary']">{{ item.enabled ? 'Activé' : 'Désactivé' }}</span></template>
				<template #cell_availability="{ item }">
					<span v-if="item.login_available" class="badge text-bg-success">Connexion configurée</span>
					<span v-else-if="item.integration_available" class="badge text-bg-success">Intégration configurée</span>
					<span v-else-if="item.protocol === 'oauth2'" class="badge text-bg-secondary">Intégration désactivée</span>
					<span v-else class="badge text-bg-warning">Connexion indisponible</span>
				</template>
				<template #cell_actions="{ item }"><button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`Modifier ${item.name}`" @click.stop="openProvider(item)"><i class="fa-solid fa-pen-to-square" aria-hidden="true" /></button></template>
			</data-table>
		</template>

		<!-- Fournisseur absent de la liste chargée : supprimé, hors droit ou URL manuelle. -->
		<section v-else class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
			<span>{{ unavailableMessage }}</span>
			<button type="button" class="btn btn-outline-secondary btn-sm" @click="backToProviderList">Retour à la liste</button>
		</section>
	</div>
</template>

<script>
import SsoProviderEditor from './editor.vue'

// Routes qui affichent le formulaire et peuvent avoir une saisie à confirmer.
const EDITOR_ROUTES = ['admin-sso-provider-new', 'admin-sso-provider-edit']

export default {
	components: { SsoProviderEditor },

	data() {
		return {
			fields: [
				{ key: 'name', label: 'Nom', sortable: true, filter: 'search' },
				{ key: 'space_title', label: 'Espace', sortable: true, filter: 'search' },
				{ key: 'protocol', label: 'Protocole', sortable: true },
				{ key: 'enabled', label: 'État' },
				{ key: 'availability', label: 'Disponibilité' },
				{ key: 'actions', label: '', class: 'text-end' },
			],
			spaceFilter: '', protocolFilter: '', statusFilter: '',
			loading: true,
			error: '',
			saving: false,
			removeEditorGuard: null,
		}
	},

	computed: {
		store() { return this.stores.useAdminSsoProvidersStore() },
		providers() { return this.store.providers },
		spaces() { return this.store.spaces },

		// La ressource affichée vient de l'URL : un rechargement de page reste cohérent.
		routeProviderId() {
			const providerId = Number(this.$route.params.providerId)
			return Number.isInteger(providerId) && providerId > 0 ? providerId : null
		},
		isProviderList() { return this.$route.name === 'admin-sso-providers' },
		isProviderCreate() { return this.$route.name === 'admin-sso-provider-new' },
		isProviderEditor() { return this.isProviderCreate || this.$route.name === 'admin-sso-provider-edit' },

		// Un fournisseur absent de la liste n'appartient pas aux espaces autorisés.
		selectedProvider() {
			if (this.routeProviderId === null) return null

			return (this.providers ?? []).find(provider => provider.id === this.routeProviderId) ?? null
		},

		// Pendant une écriture, garder l'éditeur monté jusqu'à la navigation :
		// une suppression retire le fournisseur de la liste rechargée.
		canOpenEditor() { return this.isProviderCreate || this.selectedProvider !== null || this.saving },

		unavailableMessage() {
			return 'Ce fournisseur est introuvable ou vous n’avez pas le droit de le modifier.'
		},

		filteredProviders() {
			return (this.providers ?? []).filter(item =>
				(!this.spaceFilter || String(item.space_id) === this.spaceFilter)
				&& (!this.protocolFilter || item.protocol === this.protocolFilter)
				&& (!this.statusFilter || (
					(this.statusFilter === 'enabled' && item.enabled)
					|| (this.statusFilter === 'disabled' && !item.enabled)
					|| (this.statusFilter === 'configured' && item.login_available)
					|| (this.statusFilter === 'unavailable' && !item.login_available)
				)))
		},
	},

	async mounted() {
		// Le shell ne rend pas de router-view : un garde de la page couvre son éditeur.
		// Sans lui, quitter un formulaire modifié perdrait la saisie sans confirmation.
		this.removeEditorGuard = this.$router.beforeEach(async (to, from) => {
			if (!EDITOR_ROUTES.includes(from.name)) return true

			const editor = this.$refs.providerEditor
			if (editor?.canLeave && !await editor.canLeave()) return false

			return true
		})

		await this.loadProviders()
	},

	beforeUnmount() {
		this.removeEditorGuard?.()
	},

	methods: {
		async loadProviders() {
			this.loading = this.store.providers === null
			this.error = ''

			try {
				await this.store.load()
			} catch (_) {
				this.error = 'Impossible de charger les fournisseurs SSO.'
			} finally {
				this.loading = false
			}
		},

		openCreate() {
			this.$router.push({ name: 'admin-sso-provider-new' })
		},

		openProvider(provider) {
			if (!provider?.id) return

			this.$router.push({ name: 'admin-sso-provider-edit', params: { providerId: provider.id } })
		},

		backToProviderList() {
			// La promesse permet d'attendre la navigation dans un enregistrement.
			return this.$router.push({ name: 'admin-sso-providers' })
		},

		async deleteProvider() {
			if (this.saving || this.routeProviderId === null) return

			const name = this.selectedProvider?.name ?? 'ce fournisseur'
			if (!await this.askYesNoAsync(`Supprimer définitivement le fournisseur SSO « ${name} » ? Les autorisations OAuth liées seront supprimées.`)) return

			this.saving = true
			try {
				await this.store.delete(this.routeProviderId)
				this.showModaleSuccess('Fournisseur supprimé.')
				await this.backToProviderList()
			} catch (_) {
				// Le refus du serveur (comptes encore liés) est déjà présenté par le client API.
			} finally {
				this.saving = false
			}
		},

		async saveProvider(values) {
			if (this.saving) return

			this.saving = true
			try {
				if (this.routeProviderId === null) {
					await this.store.create(values)
					this.showModaleSuccess('Fournisseur créé.')
				} else {
					await this.store.update(this.routeProviderId, values)
					this.showModaleSuccess()
				}

				await this.backToProviderList()
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
/* Conteneur de page : la barre d'outils et le tableau restent groupés sur grand écran. */
.sso-page {
	max-width: 1100px;
}
</style>
