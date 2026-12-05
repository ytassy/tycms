<template>
	<div class="card mt-4">
		<div class="card-body">
			<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
				<div>
					<h3 class="h5 mb-1">Fichier GeoLite2-City</h3>
					<p class="text-body-secondary mb-0">
						Le fichier local sert à la géolocalisation des nouvelles sessions.
						Il est stocké hors de la racine HTTP et n’est jamais exposé par le serveur.
					</p>
				</div>
				<button type="button" class="btn btn-outline-primary" :disabled="!canUpdate" @click="updateNow">
					<span v-if="updating" class="spinner-border spinner-border-sm me-2" aria-hidden="true" />
					Mettre à jour maintenant
				</button>
			</div>

			<div v-if="loading" class="mt-3"><spinner /></div>

			<template v-else-if="status">
				<div class="row g-3 mt-1">
					<div class="col-sm-6 col-lg-3">
						<div class="text-body-secondary small">Fichier</div>
						<div class="fw-semibold">
							<span v-if="status.file_exists">{{ formatBytes(status.file_size) }}</span>
							<span v-else class="text-warning">Absent</span>
						</div>
					</div>
					<div class="col-sm-6 col-lg-3">
						<div class="text-body-secondary small">Dernière modification</div>
						<div class="fw-semibold">{{ status.modified_at ? formatDate(status.modified_at) : '—' }}</div>
					</div>
					<div class="col-sm-6 col-lg-3">
						<div class="text-body-secondary small">Identifiants</div>
						<div class="fw-semibold">
							<span v-if="status.configured" class="text-success">Complets et lisibles</span>
							<span v-else class="text-warning">À compléter</span>
						</div>
					</div>
					<div class="col-sm-6 col-lg-3">
						<div class="text-body-secondary small">Mise à jour automatique</div>
						<div class="fw-semibold">
							{{ status.auto_update ? `Tous les ${status.interval_days} jours` : 'Désactivée' }}
						</div>
					</div>
				</div>

				<div v-if="status.license_error" class="alert alert-warning mt-3 mb-0" role="alert">
					{{ status.license_error }}
				</div>
				<div v-else-if="status.last_error" class="alert alert-warning mt-3 mb-0" role="alert">
					Dernière erreur : {{ status.last_error }}
				</div>
				<div v-else-if="status.stale" class="alert alert-info mt-3 mb-0" role="status">
					Le fichier est absent ou plus ancien que l’intervalle prévu.
					<span v-if="status.auto_update">Le prochain CRON horaire tentera la mise à jour.</span>
					<span v-else>La mise à jour automatique est désactivée.</span>
				</div>

				<p class="form-text mt-3 mb-0">
					La mise à jour utilise les identifiants enregistrés : ce bouton enregistre d’abord le formulaire.
					Si l’hébergeur interrompt la requête, le CRON reprendra le téléchargement.
				</p>
			</template>

			<div v-if="notice" class="alert alert-success mt-3 mb-0" role="status">{{ notice }}</div>
			<div v-if="error" class="alert alert-warning mt-3 mb-0" role="alert">{{ error }}</div>
		</div>
	</div>
</template>

<script>
/**
 * Panneau de mise à jour GeoLite2 de la configuration du suivi.
 *
 * Il ne renvoie jamais la clé MaxMind : le serveur expose seulement si elle
 * est enregistrée et lisible. Le bouton enregistre la configuration courante
 * avant de lancer le téléchargement, afin que les identifiants saisis soient
 * réellement utilisés.
 */
export default {
	props: {
		spaceId: { type: Number, required: true },
		draftParams: { type: Object, required: true },
		saving: { type: Boolean, default: false },
		save: { type: Function, required: true },
	},

	data() {
		return {
			status: null,
			loading: false,
			updating: false,
			notice: '',
			error: '',
		}
	},

	computed: {
		hasDraftCredentials() {
			const account = String(this.draftParams?.maxmind_account_id ?? '').trim()
			const key = String(this.draftParams?.maxmind_license_key ?? '').trim()

			return account !== '' && (key !== '' || this.status?.license_key_set === true)
		},

		canUpdate() {
			return !this.loading && !this.updating && !this.saving
				&& (this.status?.configured === true || this.hasDraftCredentials)
		},
	},

	watch: {
		spaceId() {
			this.notice = ''
			this.error = ''
			this.loadStatus()
		},
	},

	async mounted() {
		await this.loadStatus()
	},

	methods: {
		async loadStatus() {
			this.loading = true

			try {
				this.status = await this.api.get('/administrator/api/tracking/maxmind/status')
			} catch {
				this.error = 'Le statut du fichier GeoLite2 n’a pas pu être chargé.'
			} finally {
				this.loading = false
			}
		},

		async updateNow() {
			if (!this.canUpdate) return

			this.updating = true
			this.notice = ''
			this.error = ''

			try {
				// Enregistrer d'abord le formulaire évite d'utiliser les anciens
				// identifiants alors que l'administrateur vient de les modifier.
				await this.save(this.draftParams)

				const result = await this.api.post('/administrator/api/tracking/maxmind/update', {})
				if (result?.ok === true) {
					this.notice = result.message || 'Le fichier GeoLite2 a été mis à jour.'
				} else {
					this.error = result?.message || 'La mise à jour GeoLite2 n’a pas abouti.'
				}

				if (result?.status) {
					this.status = result.status
				}
				await this.loadStatus()
			} catch {
				this.error = 'La mise à jour GeoLite2 a échoué.'
				await this.loadStatus()
			} finally {
				this.updating = false
			}
		},

		formatBytes(bytes) {
			const value = Number(bytes ?? 0)
			if (!Number.isFinite(value) || value <= 0) return '—'
			if (value < 1024) return `${value} o`
			if (value < 1024 * 1024) return `${(value / 1024).toFixed(1)} Ko`
			if (value < 1024 * 1024 * 1024) return `${(value / (1024 * 1024)).toFixed(1)} Mo`

			return `${(value / (1024 * 1024 * 1024)).toFixed(1)} Go`
		},

		formatDate(iso) {
			const date = new Date(iso)
			if (Number.isNaN(date.getTime())) return '—'

			return date.toLocaleString()
		},
	},
}
</script>
