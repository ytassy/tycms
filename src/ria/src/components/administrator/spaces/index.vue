<template>
	<div class="space-page">
		<div v-if="loading" class="py-4 text-center"><spinner /></div>

		<div v-else-if="error" class="alert alert-warning" role="alert">
			<span>{{ error }}</span>
			<button type="button" class="btn btn-outline-secondary btn-sm ms-2" @click="loadSpaces">Réessayer</button>
		</div>

		<!-- Édition d'un espace, en pleine page -->
		<SpaceEditor
			v-else-if="isSpaceEditor && canOpenEditor"
			ref="spaceEditor"
			:key="routeSpaceId ?? 'new'"
			:space-id="routeSpaceId"
			:saving="saving"
			@close="backToSpaceList"
			@save="saveSpace"
			@delete="deleteSpace"
		/>

		<!-- Liste des espaces et leurs réglages transverses -->
		<template v-else-if="isSpaceList">
			<div class="d-flex justify-content-end mb-2">
				<button v-if="canCreate" type="button" class="btn btn-primary btn-sm" :disabled="languageSaving || navigationSaving" @click="openCreate">
					<i class="fa-solid fa-plus" aria-hidden="true"></i> Ajouter un espace
				</button>
			</div>

			<data-table
				:fields="fields"
				:items="spaces"
				:pagination-enabled="true"
				:row-hover="true"
				:clickable-row="true"
				:auto-scroll-enabled="true"
				default-sort-key="title"
				@click:row="openEdit"
			>
				<template #cell_hosts="{ item }">{{ item.hosts?.join(', ') || '—' }}</template>
				<template #cell_actions="{ item }">
					<button type="button" class="btn btn-outline-primary btn-sm" :disabled="languageSaving || navigationSaving || !item.can_edit" title="Modifier" @click.stop="openEdit(item)">
						<i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span class="visually-hidden">Modifier</span>
					</button>
				</template>
			</data-table>

			<section class="card mt-4" aria-labelledby="space-navigation-heading">
				<div class="card-body">
					<h2 id="space-navigation-heading" class="h5 card-title">Navigation</h2>
					<p class="text-body-secondary small">Choisissez l’espace, puis associez son accueil général et ses accueils par langue aux entrées de menu.</p>
					<div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Espace pour la navigation">
						<button v-for="space in spaces" :key="space.id" type="button"
							:class="['btn', 'btn-sm', 'rounded-pill', space.id === selectedLanguageSpaceId ? 'btn-primary' : 'btn-outline-primary']"
							:aria-pressed="space.id === selectedLanguageSpaceId" :disabled="languageSaving || navigationSaving"
							@click="selectLanguageSpace(space.id)">{{ space.title || `Espace #${space.id}` }}</button>
					</div>
					<SpaceNavigationEditor v-if="selectedLanguageSpace" :key="selectedLanguageSpace.id" ref="navigationEditor" :space-id="selectedLanguageSpace.id" :busy="languageSaving" @busy-change="navigationSaving = $event" @dirty-change="navigationDirty = $event" />
				</div>
			</section>

			<section class="card mt-4" aria-labelledby="space-languages-heading">
				<div class="card-body">
					<h2 id="space-languages-heading" class="h5 card-title">Langues par espace</h2>
					<p class="text-body-secondary small">Un nouvel espace démarre en français. Choisissez-le ici pour ajouter d’autres langues.</p>
					<div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Espace à configurer">
						<button v-for="space in spaces" :key="space.id" type="button"
							:class="['btn', 'btn-sm', 'rounded-pill', space.id === selectedLanguageSpaceId ? 'btn-primary' : 'btn-outline-primary']"
							:aria-pressed="space.id === selectedLanguageSpaceId" :disabled="languageSaving || navigationSaving"
							@click="selectLanguageSpace(space.id)">{{ space.title || `Espace #${space.id}` }}</button>
					</div>
					<SpaceLanguagesEditor v-if="selectedLanguageSpace" :key="selectedLanguageSpace.id" :space-id="selectedLanguageSpace.id" :busy="navigationSaving" @busy-change="languageSaving = $event" @dirty-change="languagesDirty = $event" @saved="$refs.navigationEditor?.refreshLanguages()" />
				</div>
			</section>

			
		</template>

		<!-- Espace absent de la liste chargée ou droit manquant. -->
		<section v-else class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
			<span>{{ unavailableMessage }}</span>
			<button type="button" class="btn btn-outline-secondary btn-sm" @click="backToSpaceList">Retour à la liste</button>
		</section>
	</div>
</template>

<script>
import SpaceEditor from './editor.vue'
import SpaceLanguagesEditor from './SpaceLanguagesEditor.vue'
import SpaceNavigationEditor from './SpaceNavigationEditor.vue'

// Routes qui affichent le formulaire d'espace et peuvent avoir une saisie à confirmer.
const EDITOR_ROUTES = ['admin-space-new', 'admin-space-edit']

export default {
	components: { SpaceEditor, SpaceLanguagesEditor, SpaceNavigationEditor },

	data() {
		return {
			fields: [
				{ key: 'title', label: 'Nom', sortable: true, filter: 'search' },
				{ key: 'parent_title', label: 'Espace parent', sortable: true, filter: 'search' },
				{ key: 'template', label: 'Template', sortable: true, filter: 'search' },
				{ key: 'hosts', label: 'Hôtes', sortable: false, filter: 'search' },
				{ key: 'actions', label: '', class: 'text-end' },
			],
			loading: true,
			error: '',
			selectedLanguageSpaceId: null,
			languageSaving: false,
			languagesDirty: false,
			navigationSaving: false,
			navigationDirty: false,
			saving: false,
			removeEditorGuard: null,
		}
	},

	computed: {
		adminSpacesStore() { return this.stores.useAdminSpacesStore() },
		spaces() {
			const titles = Object.fromEntries((this.adminSpacesStore.spaces ?? []).map(space => [space.id, space.title]))
			return (this.adminSpacesStore.spaces ?? []).map(space => ({
				...space,
				parent_title: space.parent_id === null ? '—' : (titles[space.parent_id] ?? `Espace #${space.parent_id}`),
			}))
		},

		// La ressource affichée vient de l'URL : un rechargement de page reste cohérent.
		routeSpaceId() {
			const spaceId = Number(this.$route.params.spaceId)
			return Number.isInteger(spaceId) && spaceId > 0 ? spaceId : null
		},
		isSpaceList() { return this.$route.name === 'admin-spaces' },
		isSpaceCreate() { return this.$route.name === 'admin-space-new' },
		isSpaceEditor() { return this.isSpaceCreate || this.$route.name === 'admin-space-edit' },
		canCreate() { return this.spaces.some(space => space.can_admin) },
		selectedLanguageSpace() { return this.spaces.find(space => space.id === this.selectedLanguageSpaceId) ?? null },

		// Un espace absent de la liste n'est pas éditable par ce compte.
		selectedSpace() {
			if (this.routeSpaceId === null) return null

			return this.spaces.find(space => space.id === this.routeSpaceId) ?? null
		},

		// Pendant une écriture, garder l'éditeur monté jusqu'à la navigation :
		// une suppression retire l'espace de la liste rechargée.
		canOpenEditor() {
			return this.isSpaceCreate ? this.canCreate : (this.selectedSpace !== null || this.saving)
		},

		unavailableMessage() {
			return this.isSpaceCreate
				? 'Vous n’avez pas le droit de créer un espace.'
				: 'Cet espace est introuvable ou vous n’avez pas le droit de le modifier.'
		},
	},

	async mounted() {
		// Le shell ne rend pas de router-view : un garde de la page couvre son éditeur.
		// Sans lui, quitter un formulaire modifié perdrait la saisie sans confirmation.
		this.removeEditorGuard = this.$router.beforeEach(async (to, from) => {
			if (!EDITOR_ROUTES.includes(from.name)) return true

			const editor = this.$refs.spaceEditor
			if (editor?.canLeave && !await editor.canLeave()) return false

			return true
		})

		await this.loadSpaces()
		this.selectedLanguageSpaceId = this.spaces[0]?.id ?? null
	},

	beforeUnmount() {
		this.removeEditorGuard?.()
	},

	methods: {
		async loadSpaces() {
			this.loading = this.adminSpacesStore.spaces === null
			this.error = ''

			try {
				await this.adminSpacesStore.loadSpaces()
			} catch (_) {
				this.error = 'Impossible de charger les espaces.'
			} finally {
				this.loading = false
			}
		},

		async selectLanguageSpace(spaceId) {
			if (this.languageSaving || this.navigationSaving || spaceId === this.selectedLanguageSpaceId) return
			if ((this.languagesDirty || this.navigationDirty) && !await this.askYesNoAsync('Abandonner les modifications non enregistrées ?')) return
			this.languagesDirty = false
			this.navigationDirty = false
			this.selectedLanguageSpaceId = spaceId
		},

		openCreate() {
			if (this.languageSaving || this.navigationSaving) return

			this.$router.push({ name: 'admin-space-new' })
		},

		openEdit(space) {
			if (!space?.can_edit || this.languageSaving || this.navigationSaving) return

			this.$router.push({ name: 'admin-space-edit', params: { spaceId: space.id } })
		},

		backToSpaceList() {
			// La promesse permet d'attendre la navigation dans un enregistrement.
			return this.$router.push({ name: 'admin-spaces' })
		},

		async saveSpace(values) {
			if (this.saving) return

			this.saving = true
			try {
				if (this.routeSpaceId === null) {
					await this.adminSpacesStore.createSpace(values)
					this.showModaleSuccess('Espace créé.')
				} else {
					await this.adminSpacesStore.updateSpace(this.routeSpaceId, values)
					this.showModaleSuccess()
				}

				// Les langues et la navigation se règlent sur la liste : y revenir.
				await this.backToSpaceList()
			} finally {
				this.saving = false
			}
		},

		async deleteSpace() {
			if (this.saving || this.routeSpaceId === null) return
			if (!await this.askYesNoAsync('Supprimer définitivement cet espace ?')) return

			this.saving = true
			try {
				const spaceId = this.routeSpaceId
				await this.adminSpacesStore.deleteSpace(spaceId)

				// Les sections transverses ne doivent pas garder un espace supprimé.
				if (this.selectedLanguageSpaceId === spaceId) this.selectedLanguageSpaceId = null

				await this.backToSpaceList()
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
/* Conteneur de page : la barre d'outils et les tableaux restent groupés sur grand écran. */
.space-page {
	max-width: 1100px;
}
</style>
