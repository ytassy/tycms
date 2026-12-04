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
				Les valeurs du formulaire lui sont transmises et peuvent être conservées dans l’historique
				Automatisation, que la réponse soit enregistrée ou non.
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

				<div v-if="selectedScenario && selectedScenario.principal_mode !== 'author'"
					class="form-text text-danger mt-1">
					Ce scénario n’est pas en mode Auteur : un visiteur anonyme ne pourra pas l’exécuter.
				</div>

				<div v-if="settings.store_responses === false && !submissionScenario"
					class="alert alert-warning py-2 small mt-2">
					Un formulaire qui n’enregistre pas les réponses doit sélectionner un scénario avant sa publication.
				</div>
			</template>
		</div>

		<div class="border-top mt-3 pt-2">
			<h3 class="h6">Préparation à l’affichage</h3>
			<p class="small text-body-secondary">
				Un seul scénario peut compléter les options, les textes, les libellés, l’aide et les placeholders.
				Il s’exécute à chaque affichage, sans trace et sans écriture.
			</p>

			<div v-if="!automationAvailable" class="alert alert-info py-2 small">
				L’extension Automatisations n’est pas active.
			</div>
			<div v-else-if="displayScenariosLoading" class="py-2"><spinner /></div>
			<div v-else-if="displayScenariosError" class="alert alert-warning py-2 small">{{ displayScenariosError }}</div>

			<template v-else>
				<label class="form-label small" for="form-display-scenario">Scénario d’affichage</label>
				<select id="form-display-scenario" v-model="displayScenario" class="form-select">
					<option :value="null">Aucun</option>
					<option v-for="scenario in displayScenarios" :key="scenario.key" :value="scenario.key">
						{{ scenario.name }}
					</option>
				</select>

				<div v-if="selectedDisplayScenarioMissing" class="alert alert-warning py-2 small mt-2">
					Le scénario d’affichage sélectionné n’est plus publié pour ce déclencheur.
				</div>

				<div v-if="selectedDisplayScenario && selectedDisplayScenario.principal_mode !== 'author'"
					class="form-text text-danger mt-1">
					Ce scénario n’est pas en mode Auteur : il ne pourra pas préparer l’affichage public.
				</div>
			</template>
		</div>

		<div class="mt-3 pb-3 border-bottom">
			<button type="button" class="btn btn-link btn-sm p-0" @click="showScenarioDocs = !showScenarioDocs">
				{{ showScenarioDocs ? 'Masquer la documentation' : 'Afficher la documentation' }}
			</button>

			<div v-if="showScenarioDocs" class="bg-body-tertiary rounded p-2 mt-2 small">
				<h4 class="h6">Scénario de soumission</h4>
				<p class="mb-1">Retourne une chaîne pour compléter la confirmation, ou une réponse standard :</p>
				<pre class="mb-2"><code>function main() {
  return res::warning("Réponse bien prise en compte.");
}</code></pre>
				<p class="mb-1">
					Les valeurs sont toujours disponibles dans
					<code>$input->answers->nom_technique</code>, que la réponse soit enregistrée ou non,
					et peuvent être conservées dans l’historique Automatisation.
					Pour une réponse enregistrée, <code>form::getAnswer($input->response_id, "nom_technique")</code>
					et <code>form::getAnswers(...)</code> acceptent l’UUID ou le nom technique pour une lecture ciblée. Une erreur
					de scénario est affichée sans annuler la réponse enregistrée.
				</p>

				<h4 class="h6 mt-3">Scénario d’affichage</h4>
				<p class="mb-1">
					Lecture seule, sans trace. Retourne un objet <code>patches</code> ; les cibles sont un UUID ou un
					nom technique de question.
				</p>
				<pre class="mb-0"><code>function main() {
  return [
    "patches" => [
      [
        "target" => "nom_technique",
        "kind" => "options",
        "options" => [
          ["value" => "event_1", "label" => "12 janvier 2026", "disabled" => false]
        ]
      ],
      ["target" => "nom_technique", "kind" => "label", "value" => "Nouveau libellé"],
      ["target" => "nom_technique", "kind" => "help", "value" => "Nouvelle aide"],
      ["target" => "nom_technique", "kind" => "placeholder", "value" => "Nouvelle invite"],
      ["target" => "UUID", "kind" => "text", "value" => "Texte préparé"]
    ]
  ];
}</code></pre>
			</div>
		</div>

		<div class="mt-3">
			<LocalizedTextField v-model="settings.previous_label" label="Libellé « Précédent »"
				:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
			<LocalizedTextField v-model="settings.next_label" label="Libellé « Suivant »"
				:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
		</div>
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
			displayScenarios: [],
			displayScenariosLoading: false,
			displayScenariosError: '',
			showScenarioDocs: false,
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
		displayScenario: {
			get() { return this.automations.display_scenario ?? null },
			set(value) { this.automations.display_scenario = value || null },
		},
		selectedDisplayScenario() {
			return this.displayScenarios.find(scenario => scenario.key === this.displayScenario) ?? null
		},
		selectedDisplayScenarioMissing() {
			return Boolean(this.displayScenario) && this.displayScenarios.length > 0 && !this.selectedDisplayScenario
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
		if (typeof this.automations.display_scenario !== 'string') this.automations.display_scenario = null

		this.loadScenarios()
		this.loadDisplayScenarios()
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
		async loadDisplayScenarios() {
			if (!this.automationAvailable || !this.spaceId) return
			this.displayScenariosLoading = true
			this.displayScenariosError = ''
			try {
				const response = await this.api.get('/administrator/api/automation/scenario-choices', {
					spaceId: this.spaceId,
					triggerId: 'form.display.prepare',
				})
				this.displayScenarios = Array.isArray(response?.scenarios) ? response.scenarios : []
			} catch (exception) {
				this.displayScenariosError = exception.response?.data?.message
					|| 'Impossible de charger les scénarios d’affichage.'
			} finally {
				this.displayScenariosLoading = false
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
