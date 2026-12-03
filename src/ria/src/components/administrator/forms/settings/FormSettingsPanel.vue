<template>
	<div>
		<h2 class="h5">Paramètres généraux</h2>

		<div class="mb-3">
			<label class="form-label" for="form-admin-title">Titre d’administration</label>
			<input id="form-admin-title" class="form-control" maxlength="255" :value="adminTitle"
				@input="$emit('update:admin-title', $event.target.value)">
		</div>

		<div class="form-check mb-2">
			<input id="form-require-auth" v-model="settings.require_authentication" class="form-check-input"
				type="checkbox" @change="onAuthenticationChange">
			<label class="form-check-label" for="form-require-auth">Authentification requise</label>
		</div>
		<div class="form-check mb-2">
			<input id="form-one-response" v-model="settings.one_response_per_user" class="form-check-input"
				type="checkbox" :disabled="!settings.require_authentication">
			<label class="form-check-label" for="form-one-response">Une réponse par compte</label>
		</div>

		<div class="form-check mb-2">
			<input id="form-store-responses" v-model="settings.store_responses" class="form-check-input"
				type="checkbox" @change="onStoreResponsesChange">
			<label class="form-check-label" for="form-store-responses">Enregistrer les réponses</label>
		</div>
		<div class="form-text mb-3">
			Si désactivé, aucune réponse n’apparaît dans l’écran Réponses. Les valeurs sont transmises aux
			scénarios sélectionnés et peuvent être conservées dans l’historique d’automatisation.
		</div>

		<div class="mb-3">
			<label class="form-label" for="form-max-width">Largeur maximale</label>
			<input id="form-max-width" v-model.number="maxWidth" type="number" min="320" max="1600"
				class="form-control" placeholder="Pleine largeur">
			<div class="form-text">En pixels, entre 320 et 1600. Vide pour la pleine largeur.</div>
		</div>

		<div class="form-check mb-2">
			<input id="form-background-enabled" v-model="hasBackground" class="form-check-input" type="checkbox">
			<label class="form-check-label" for="form-background-enabled">Couleur de fond personnalisée</label>
		</div>
		<ColorInput v-if="hasBackground" id="form-background-color"
			:model-value="settings.background_color || '#ffffff'" :allow-alpha="false"
			@update:model-value="settings.background_color = $event" />

		<div v-if="hasBackground" class="mb-2 mt-2">
			<label class="form-label" for="form-background-text">Couleur du texte</label>
			<select id="form-background-text" v-model="settings.background_text" class="form-select">
				<option value="dark">Texte foncé (fond clair)</option>
				<option value="light">Texte clair (fond sombre)</option>
			</select>
		</div>

		<LocalizedTextField v-model="settings.success_message" label="Message de succès" mode="rich"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="2000" />

		<div class="border-top mt-3 pt-2">
			<h3 class="h6">Après soumission</h3>

			<div class="mb-2">
				<label class="form-label" for="form-after-submit">Comportement</label>
				<select id="form-after-submit" v-model="settings.after_submit.mode" class="form-select"
					@change="onAfterSubmitModeChange">
					<option value="message">Afficher le message et masquer le formulaire</option>
					<option value="reset">Afficher le message et vider les champs</option>
					<option value="redirect">Rediriger vers une page</option>
				</select>
			</div>

			<div v-if="settings.after_submit.mode === 'redirect'" class="mb-2">
				<label class="form-label" for="form-redirect-path">Chemin de destination</label>
				<input id="form-redirect-path" v-model.trim="settings.after_submit.redirect_path"
					class="form-control" maxlength="2048" placeholder="/merci">
				<div class="form-text">Chemin interne du site, commençant par /. Aucun domaine externe.</div>
			</div>
		</div>
		<div class="border-top mt-3 pt-2">
			<h3 class="h6">Automatisation à la soumission</h3>
			<p class="small text-body-secondary">
				Un seul scénario est exécuté à la soumission. Son message peut compléter la confirmation.
			</p>

			<div v-if="!automationAvailable" class="alert alert-info py-2 small">
				L’extension Automatisations n’est pas active. Aucun scénario ne peut être exécuté.
			</div>
			<div v-else-if="scenariosLoading" class="py-2"><spinner /></div>
			<div v-else-if="scenariosError" class="alert alert-warning py-2 small">{{ scenariosError }}</div>

			<template v-else>
				<label class="form-label small" for="form-submission-scenario">Scénario de soumission</label>
				<select id="form-submission-scenario" v-model="submissionScenario" class="form-select">
					<option :value="null">Aucun</option>
					<option v-for="scenario in scenarios" :key="scenario.key" :value="scenario.key">
						{{ scenario.name }}
					</option>
				</select>

				<div v-if="selectedScenarioMissing" class="alert alert-warning py-2 small mt-2">
					Le scénario actuellement sélectionné n’est plus publié pour ce déclencheur.
				</div>

				<div v-if="submissionScenario && !selectedScenarioMissing" class="form-check mt-2">
					<input id="form-show-scenario-result" v-model="settings.show_scenario_result"
						class="form-check-input" type="checkbox">
					<label class="form-check-label" for="form-show-scenario-result">
						Afficher le résultat du scénario
					</label>
				</div>

				<div v-if="selectedScenario?.principal_mode === 'trigger'" class="alert alert-warning py-2 small mt-2">
					Ce scénario utilise le principal du déclencheur. Un visiteur anonyme ne pourra pas l’exécuter :
					choisissez le mode Auteur dans Automatisations.
				</div>

				<div v-if="settings.store_responses === false && !submissionScenario"
					class="alert alert-warning py-2 small mt-2">
					Un formulaire qui n’enregistre pas les réponses doit sélectionner un scénario avant sa publication.
				</div>
			</template>
		</div>

		<hr/>

		<LocalizedTextField v-model="settings.previous_label" label="Libellé « Précédent »"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
		<LocalizedTextField v-model="settings.next_label" label="Libellé « Suivant »"
			:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
	</div>
</template>

<script>
import ColorInput from '../../../common/ColorInput.vue'
import LocalizedTextField from '../../../common/LocalizedTextField.vue'

export default {
	components: { ColorInput, LocalizedTextField },
	props: {
		settings: { type: Object, required: true },
		automations: { type: Object, required: true },
		adminTitle: { type: String, default: '' },
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
	},
	emits: ['update:admin-title'],
	data() {
		return {
			scenarios: [],
			scenariosLoading: false,
			scenariosError: '',
		}
	},
	computed: {
		maxWidth: {
			get() { return this.settings.max_width ?? '' },
			set(value) { this.settings.max_width = value === '' || value === null ? null : Number(value) },
		},
		hasBackground: {
			get() { return typeof this.settings.background_color === 'string' && this.settings.background_color !== '' },
			set(value) {
				this.settings.background_color = value ? '#ffffff' : null
				if (value && !this.settings.background_text) this.settings.background_text = 'dark'
			},
		},
		automationAvailable() { return this.conf.getExtensions().includes('plg_automation') },
		submissionScenario: {
			get() { return this.automations.submission_scenario ?? null },
			set(value) {
				this.automations.submission_scenario = value || null
				if (!value) this.settings.show_scenario_result = false
			},
		},
		selectedScenario() {
			return this.scenarios.find(scenario => scenario.key === this.submissionScenario) ?? null
		},
		selectedScenarioMissing() {
			return Boolean(this.submissionScenario) && this.scenarios.length > 0 && !this.selectedScenario
		},
	},
	created() {
		// Les contenus antérieurs n'ont pas encore ce bloc : on applique le défaut.
		if (!this.settings.after_submit) {
			this.settings.after_submit = { mode: 'message', redirect_path: '' }
		}

		if (!this.settings.background_text) this.settings.background_text = 'dark'
		if (typeof this.settings.store_responses !== 'boolean') this.settings.store_responses = true
		if (typeof this.settings.show_scenario_result !== 'boolean') this.settings.show_scenario_result = false

		// Les premiers brouillons pouvaient porter une liste : on ne garde que
		// le premier scénario pour rester sur un contrat simple.
		if (!('submission_scenario' in this.automations)) {
			const legacy = this.automations.submission_scenarios
			this.automations.submission_scenario = Array.isArray(legacy) && legacy.length ? legacy[0] : null
		}

		delete this.automations.submission_scenarios
		delete this.automations.result_scenario
		if (typeof this.automations.submission_scenario !== 'string') this.automations.submission_scenario = null

		this.loadScenarios()
	},
	methods: {
		async loadScenarios() {
			if (!this.automationAvailable || !this.spaceId) return
			this.scenariosLoading = true
			this.scenariosError = ''
			try {
				const response = await this.api.get('/administrator/api/automation/scenario-choices', {
					spaceId: this.spaceId,
					triggerId: 'form.response.submitted',
				})
				this.scenarios = Array.isArray(response?.scenarios) ? response.scenarios : []
			} catch (exception) {
				this.scenariosError = exception.response?.data?.message
					|| 'Impossible de charger les scénarios de soumission.'
			} finally {
				this.scenariosLoading = false
			}
		},
		onStoreResponsesChange() {
			if (!this.settings.store_responses) this.settings.one_response_per_user = false
		},
		onAfterSubmitModeChange() {
			if (this.settings.after_submit.mode !== 'redirect') this.settings.after_submit.redirect_path = ''
		},
		// La cardinalité par compte exige une session authentifiée.
		onAuthenticationChange() {
			if (!this.settings.require_authentication) this.settings.one_response_per_user = false
		},
	},
}
</script>
