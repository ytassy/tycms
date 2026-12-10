<template>
	<div>
		<div class="d-flex align-items-center gap-2 flex-wrap mb-3">
			<div>
				<h2 class="h4 mb-1">{{ isEditing ? 'Modifier le dataset SQL' : 'Nouveau dataset SQL' }}</h2>
				<p class="text-body-secondary mb-0">
					Le dataset est exécuté en lecture seule. Les valeurs des paramètres sont citées par le serveur.
				</p>
			</div>
			<button type="button" class="btn btn-outline-secondary ms-auto" @click="$emit('close')">
				<i class="fa-solid fa-arrow-left me-1"></i>Retour
			</button>
		</div>

		<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

		<div v-if="!tokenConfigured" class="alert alert-warning">
			L’éditeur SQL est désactivé : renseignez <code>dataviz_sql_token</code> dans
			<code>configuration.php</code>.
		</div>

		<div class="alert alert-warning py-2">
			Le SQL libre peut lire toute la base, y compris les autres Spaces. Ne l’utilisez
			qu’avec des requêtes maîtrisées.
		</div>

		<div class="card">
			<div class="card-body">
				<div class="row g-3">
					<div class="col-md-5">
						<template v-if="sqlUnlocked">
							<label class="form-label">Jeton de sécurité</label>
							<div class="alert alert-success py-2 mb-0">
								<i class="fa-solid fa-lock-open me-1"></i>
								Accès SQL déverrouillé pour cette session (1 h).
							</div>
						</template>
						<template v-else>
							<label class="form-label" for="dataviz-token">Jeton de sécurité</label>
							<input id="dataviz-token" v-model="token" type="password" class="form-control"
								autocomplete="off" placeholder="Valeur de dataviz_sql_token">
							<div class="form-text">
								Une validation réussie le mémorise pour une heure dans la session serveur ;
								il n’est jamais conservé dans le navigateur.
							</div>
						</template>
					</div>
					<div class="col-md-7">
						<label class="form-label" for="dataviz-title">Titre</label>
						<input id="dataviz-title" v-model="form.title" class="form-control" maxlength="255">
					</div>
					<div class="col-12">
						<label class="form-label" for="dataviz-description">Description</label>
						<input id="dataviz-description" v-model="form.description" class="form-control" maxlength="2000">
					</div>
					<div class="col-12">
						<label class="form-label" for="dataviz-sql">Requête SQL</label>
						<code_editor v-model="form.sql" syntax="sql" input-id="dataviz-sql"
							wrap-lines :max-bytes="20000" aria-label="Requête SQL"
							class="dataviz-sql-editor" />
						<div class="form-text">
							Variables : <code v-text="'{{nom}}'"></code>, blocs optionnels <code>[[ ... ]]</code>.
							Exemple : <code v-text="'[[ AND space_id={{space_id}} ]]'"></code>.
							<code v-text="'{{space_id}}'"></code> est injecté par le serveur.
						</div>
					</div>
					<div class="col-md-3">
						<label class="form-label" for="dataviz-mode">Mode</label>
						<select id="dataviz-mode" v-model="form.mode" class="form-select">
							<option value="detail">Détail</option>
							<option value="aggregate">Agrégé</option>
						</select>
					</div>
					<div class="col-md-3">
						<label class="form-label" for="dataviz-max-rows">Limite de lignes</label>
						<input id="dataviz-max-rows" v-model.number="form.max_rows" type="number"
							min="1" max="5000" class="form-control">
					</div>
				</div>

				<hr>

				<div class="d-flex align-items-center">
					<h3 class="h5 mb-0">Paramètres</h3>
					<button type="button" class="btn btn-outline-secondary btn-sm ms-auto" @click="addParameter">
						<i class="fa-solid fa-plus me-1"></i>Ajouter
					</button>
				</div>

				<p class="form-text mt-2 mb-0">
					<strong><code>space_id</code> est réservé au moteur.</strong>
					Il est injecté automatiquement avec le Space courant : ne le déclarez pas
					comme paramètre. Vous pouvez toujours l’utiliser dans la requête via
					<code v-text="'{{space_id}}'"></code>.
				</p>

				<p v-if="!form.parameters.length" class="text-body-secondary mt-2 mb-0">Aucun paramètre.</p>

				<div v-for="(parameter, index) in form.parameters" :key="index" class="border rounded p-2 mt-2">
					<div class="row g-2 align-items-end">
						<div class="col-md-2">
							<label class="form-label">Nom</label>
							<input v-model="parameter.name" class="form-control form-control-sm font-monospace"
								placeholder="date_begin">
							<div v-if="parameter.name.trim() === 'space_id'" class="form-text text-danger">
								Nom réservé au moteur.
							</div>
						</div>
						<div class="col-md-3">
							<label class="form-label">Libellé</label>
							<input v-model="parameter.label" class="form-control form-control-sm">
						</div>
						<div class="col-md-2">
							<label class="form-label">Type</label>
							<select v-model="parameter.type" class="form-select form-select-sm">
								<option v-for="type in parameterTypes" :key="type.value" :value="type.value">
									{{ type.label }}
								</option>
							</select>
						</div>
						<div class="col-md-2">
							<label class="form-label">Défaut</label>
							<input v-model="parameter.default" class="form-control form-control-sm" placeholder="Aucun">
						</div>
						<div class="col-md-2">
							<button type="button" class="btn btn-outline-danger btn-sm w-100"
								@click="removeParameter(index)">
								Retirer
							</button>
						</div>
					</div>
					<div v-if="parameter.type === 'select'" class="mt-2">
						<label class="form-label">Choix (une ligne : valeur|libellé)</label>
						<textarea v-model="parameter.choicesText" class="form-control form-control-sm font-monospace"
							rows="3" placeholder="direct|Direct"></textarea>
					</div>
				</div>

				<hr>

				<h3 class="h5">Tester</h3>
				<p v-if="!form.parameters.length" class="text-body-secondary">
					Aucun paramètre à saisir : le bouton utilise les valeurs par défaut.
				</p>
				<div v-else class="row g-2">
					<div v-for="parameter in form.parameters" :key="'test-' + parameter.name" class="col-md-3">
						<label class="form-label">{{ parameter.label || parameter.name }}</label>
						<select v-if="parameter.type === 'boolean'" v-model="testValues[parameter.name]"
							class="form-select form-select-sm">
							<option value="">Non renseigné</option>
							<option value="1">Oui</option>
							<option value="0">Non</option>
						</select>
						<select v-else-if="parameter.type === 'select'" v-model="testValues[parameter.name]"
							class="form-select form-select-sm">
							<option value="">Non renseigné</option>
							<option v-for="choice in parseChoices(parameter.choicesText)" :key="choice.value"
								:value="choice.value">{{ choice.label }}</option>
						</select>
						<input v-else-if="parameter.type === 'date'" v-model="testValues[parameter.name]"
							type="date" class="form-control form-control-sm">
						<input v-else-if="parameter.type === 'datetime'" v-model="testValues[parameter.name]"
							type="datetime-local" class="form-control form-control-sm">
						<input v-else-if="parameter.type === 'number'" v-model="testValues[parameter.name]"
							type="number" class="form-control form-control-sm">
						<input v-else v-model="testValues[parameter.name]" class="form-control form-control-sm"
							:placeholder="parameter.type === 'list' ? 'a, b' : ''">
					</div>
				</div>

				<div class="mt-2">
					<button type="button" class="btn btn-outline-secondary btn-sm"
						:disabled="testing || !canUseSql" @click="test">
						<span v-if="testing" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
						Tester la requête
					</button>
				</div>

				<div v-if="testResult" class="mt-3">
					<div v-if="testResult.truncated" class="alert alert-info py-1">
						Résultat tronqué à {{ testResult.rows.length }} lignes.
					</div>
					<div class="table-responsive" style="max-height: 320px;">
						<table class="table table-sm table-bordered mb-0">
							<thead>
								<tr>
									<th v-for="column in testResult.columns" :key="column.name">
										{{ column.name }}
										<span class="text-body-secondary">({{ column.type }})</span>
									</th>
								</tr>
							</thead>
							<tbody>
								<tr v-for="(row, index) in testResult.rows" :key="index">
									<td v-for="column in testResult.columns" :key="column.name">
										{{ row[column.name] }}
									</td>
								</tr>
								<tr v-if="!testResult.rows.length">
									<td :colspan="testResult.columns.length" class="text-body-secondary">
										Aucune ligne.
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="card-footer d-flex flex-wrap gap-2 align-items-center">
				<button type="button" class="btn btn-outline-secondary" :disabled="saving || testing"
					@click="$emit('close')">Retour</button>
				<button v-if="isEditing" type="button" class="btn btn-outline-danger" :disabled="saving || testing"
					@click="remove">Supprimer</button>
				<div class="ms-auto d-flex gap-2">
					<button type="button" class="btn btn-outline-primary ctrl-s"
						:disabled="saving || testing || !canSubmit" @click="save(false)">
						<span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
						Enregistrer
					</button>
					<button type="button" class="btn btn-primary"
						:disabled="saving || testing || !canSubmit" @click="save(true)">
						Enregistrer et fermer
					</button>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
function emptyForm() {
	return { title: '', description: '', sql: '', mode: 'detail', max_rows: 1000, parameters: [] }
}

export default {
	props: {
		directory: { type: Object, required: true },
		datasetId: { type: Number, default: null },
	},
	emits: ['saved', 'close'],
	data() {
		return {
			form: emptyForm(),
			token: '',
			localUnlocked: false,
			unlockRejected: false,
			savedDataset: null,
			testValues: {},
			testResult: null,
			error: '',
			saving: false,
			testing: false,
			parameterTypes: [
				{ value: 'string', label: 'Texte' },
				{ value: 'number', label: 'Nombre' },
				{ value: 'boolean', label: 'Booléen' },
				{ value: 'date', label: 'Date' },
				{ value: 'datetime', label: 'Date et heure' },
				{ value: 'select', label: 'Liste fermée' },
				{ value: 'list', label: 'Liste de valeurs' },
			],
		}
	},
	computed: {
		isEditing() {
			return this.datasetId !== null
		},
		dataset() {
			if (this.datasetId === null) return null
			const reference = `sql:${this.datasetId}`
			const found = (this.directory.datasets ?? []).find(dataset => dataset.id === reference)
			if (found) return found
			return this.savedDataset?.id === reference ? this.savedDataset : null
		},
		tokenConfigured() {
			return this.directory.sql_token_configured === true
		},
		sqlUnlocked() {
			return !this.unlockRejected
				&& (this.localUnlocked || this.directory.sql_unlocked === true)
		},
		canUseSql() {
			return this.tokenConfigured && (this.sqlUnlocked || this.token.trim() !== '')
		},
		canSubmit() {
			return this.canUseSql
				&& this.form.title.trim() !== ''
				&& this.form.sql.trim() !== ''
		},
	},
	watch: {
		datasetId: {
			immediate: true,
			handler() { this.loadFromDataset() },
		},
	},
	methods: {
		loadFromDataset() {
			this.testValues = {}
			this.testResult = null
			this.error = ''

			if (this.datasetId === null) {
				this.form = emptyForm()
				this.savedDataset = null
				return
			}

			const dataset = this.dataset

			if (!dataset) {
				this.error = 'Dataset introuvable.'
				return
			}

			this.form = {
				title: dataset.label ?? '',
				description: dataset.description ?? '',
				sql: dataset.sql ?? '',
				mode: dataset.mode ?? 'detail',
				max_rows: dataset.max_rows ?? 1000,
				parameters: (dataset.parameters ?? []).map(parameter => ({
					name: parameter.name ?? '',
					label: parameter.label ?? '',
					type: parameter.type ?? 'string',
					default: this.defaultToInput(parameter),
					choicesText: (parameter.choices ?? []).map(choice => `${choice.value}|${choice.label}`).join('\n'),
				})),
			}
		},
		addParameter() {
			this.form.parameters.push({ name: '', label: '', type: 'string', default: '', choicesText: '' })
		},
		removeParameter(index) {
			const parameter = this.form.parameters[index]
			if (parameter?.name) delete this.testValues[parameter.name]
			this.form.parameters.splice(index, 1)
		},
		defaultToInput(parameter) {
			const value = parameter.default
			if (value === null || value === undefined) return ''
			if (Array.isArray(value)) return value.join(', ')
			if (typeof value === 'boolean') return value ? '1' : '0'
			return String(value)
		},
		parseChoices(text) {
			return String(text || '')
				.split(/\r?\n/)
				.map(line => {
					const [value, ...label] = line.split('|')
					const trimmed = String(value ?? '').trim()
					if (trimmed === '') return null
					return { value: trimmed, label: label.join('|').trim() || trimmed }
				})
				.filter(Boolean)
		},
		normalizeDefault(parameter) {
			const value = parameter.default
			if (value === '' || value === null || value === undefined) return null
			if (parameter.type === 'number') {
				const number = Number(value)
				return Number.isFinite(number) ? number : value
			}
			if (parameter.type === 'boolean') {
				if (value === '1' || value === true || value === 'true') return true
				if (value === '0' || value === false || value === 'false') return false
				return value
			}
			if (parameter.type === 'list') {
				return String(value).split(',').map(item => item.trim()).filter(Boolean)
			}
			return String(value)
		},
		buildPayload() {
			return {
				title: this.form.title.trim(),
				description: this.form.description.trim(),
				sql: this.form.sql.trim(),
				mode: this.form.mode,
				max_rows: Number(this.form.max_rows) || 1000,
				parameters: this.form.parameters.map(parameter => ({
					name: String(parameter.name || '').trim(),
					label: String(parameter.label || '').trim(),
					type: parameter.type,
					default: this.normalizeDefault(parameter),
					choices: parameter.type === 'select' ? this.parseChoices(parameter.choicesText) : [],
				})),
			}
		},
		buildTestValues() {
			const values = {}
			for (const parameter of this.form.parameters) {
				const name = String(parameter.name || '').trim()
				const raw = this.testValues[name]
				if (!name || raw === '' || raw === null || raw === undefined) continue
				if (parameter.type === 'number') values[name] = Number(raw)
				else if (parameter.type === 'boolean') values[name] = raw === '1' || raw === true
				else if (parameter.type === 'list') {
					values[name] = String(raw).split(',').map(item => item.trim()).filter(Boolean)
				} else if (parameter.type === 'datetime') values[name] = String(raw).replace('T', ' ')
				else values[name] = raw
			}
			return values
		},
		tokenOptions() {
			if (this.sqlUnlocked) return {}
			return { headers: { 'X-Dataviz-Sql-Token': this.token } }
		},
		ensureSqlAccess() {
			if (this.sqlUnlocked) return true
			if (this.token.trim() !== '') return true
			this.error = 'Le jeton de sécurité est obligatoire pour cette opération.'
			return false
		},
		handleApiError(error, fallback) {
			const message = error?.response?.data?.message || fallback
			this.error = message
			if (String(message).includes('Jeton de sécurité') || String(message).includes('Jeton SQL')) {
				this.unlockRejected = true
				this.localUnlocked = false
			}
		},
		async test() {
			if (!this.ensureSqlAccess()) return
			this.testing = true
			this.testResult = null
			this.error = ''
			try {
				const payload = this.buildPayload()
				this.testResult = await this.api.post('/administrator/api/dataviz/test', {
					data: { sql: payload.sql, parameters: payload.parameters, values: this.buildTestValues() },
				}, false, this.tokenOptions())
				this.localUnlocked = true
				this.unlockRejected = false
				this.token = ''
			} catch (error) {
				this.testResult = null
				this.handleApiError(error, 'Le test a échoué.')
			} finally {
				this.testing = false
			}
		},
		async save(closeAfter) {
			if (!this.canSubmit) return
			this.saving = true
			this.error = ''
			try {
				const payload = this.buildPayload()
				const url = this.isEditing
					? `/administrator/api/dataviz/datasets/${this.datasetId}/update`
					: '/administrator/api/dataviz/datasets'
				const result = await this.api.post(url, { data: payload }, false, this.tokenOptions())

				this.localUnlocked = true
				this.unlockRejected = false
				this.token = ''
				this.savedDataset = result
				this.$emit('saved', result)

				if (closeAfter) {
					this.$emit('close')
					return
				}

				if (!this.isEditing) {
					const id = Number(String(result.id || '').replace('sql:', ''))
					this.$router.replace({ name: 'admin-dataviz-dataset-edit', params: { datasetId: id } })
				}
			} catch (error) {
				this.handleApiError(error, 'L’enregistrement a échoué.')
			} finally {
				this.saving = false
			}
		},
		async remove() {
			if (!this.isEditing) return
			const confirmed = await this.askYesNoAsync('Supprimer définitivement ce dataset SQL ?')
			if (!confirmed || !this.ensureSqlAccess()) return
			this.saving = true
			this.error = ''
			try {
				await this.api.post(
					`/administrator/api/dataviz/datasets/${this.datasetId}/delete`,
					{},
					false,
					this.tokenOptions(),
				)
				this.$emit('saved', null)
				this.$emit('close')
			} catch (error) {
				this.handleApiError(error, 'La suppression a échoué.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.dataviz-sql-editor :deep(.cm-editor) {
	min-height: 22rem;
}
</style>
