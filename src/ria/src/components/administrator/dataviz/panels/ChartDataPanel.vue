<template>
	<div>
		<h2 class="h5 mb-3">Données</h2>

		<template v-if="form.type !== 'number'">
			<div class="mb-3">
				<label class="form-label">Dimensions</label>
				<p class="form-text mb-2">
					L’ordre définit les niveaux : anneaux du camembert, axe puis séries
					colorées, ou colonnes du tableau.
				</p>

				<div v-for="(name, index) in form.dimensions" :key="name"
					class="chart-dimension-card">
					<span class="badge text-bg-light">{{ index + 1 }}</span>
					<span class="text-truncate">{{ columnLabel(name) }}</span>
					<span class="badge text-bg-light">{{ columnType(name) }}</span>
					<div class="ms-auto d-flex align-items-center gap-1">
						<button type="button" class="btn btn-link btn-sm p-0"
							:disabled="index === 0" title="Monter la dimension"
							aria-label="Monter la dimension" @click="moveDimension(index, -1)">
							<i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
						</button>
						<button type="button" class="btn btn-link btn-sm p-0"
							:disabled="index >= form.dimensions.length - 1"
							title="Descendre la dimension" aria-label="Descendre la dimension"
							@click="moveDimension(index, 1)">
							<i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
						</button>
						<button type="button" class="btn btn-link btn-sm p-0 text-danger"
							:disabled="form.dimensions.length <= 1 && form.type !== 'table'"
							title="Retirer la dimension" aria-label="Retirer la dimension"
							@click="removeDimension(index)">
							<i class="fa-solid fa-xmark" aria-hidden="true"></i>
						</button>
					</div>
				</div>

				<p v-if="form.type === 'table' && !form.dimensions.length"
					class="text-body-secondary small mb-2">
					Aucune dimension : le tableau affiche les lignes brutes du dataset.
				</p>

				<select v-model="newDimension" class="form-select form-select-sm"
					:disabled="form.dimensions.length >= maxDimensions || !availableDimensions.length"
					@change="addDimension">
					<option value="">Ajouter une dimension…</option>
					<option v-for="column in availableDimensions" :key="column.name"
						:value="column.name">{{ column.label }} ({{ column.type }})</option>
				</select>
				<p v-if="form.dimensions.length >= maxDimensions" class="form-text mb-0">
					Trois dimensions au maximum.
				</p>
			</div>

			<div v-if="isTemporalDimension" class="mb-3">
				<label class="form-label" for="chart-granularity">Granularité</label>
				<select id="chart-granularity" v-model="form.date_granularity" class="form-select">
					<option value="day">Jour</option>
					<option value="week">Semaine</option>
					<option value="month">Mois</option>
					<option value="year">Année</option>
				</select>
				<p class="form-text mb-0">Appliquée à toutes les dimensions temporelles.</p>
			</div>
		</template>

		<div v-if="isRawTable">
			<p class="text-body-secondary mt-3 mb-2">
				Toutes les lignes du dataset sont affichées sans agrégation. Choisissez les colonnes
				et leur format.
			</p>

			<h3 class="h6 mt-4">Colonnes</h3>
			<p class="form-text mb-2">
				Le tableau de l’aperçu ajoute une recherche et une pagination côté navigateur.
				Pour filtrer la requête, utilisez l’onglet Filtres. Utilisez les flèches pour
				réordonner les colonnes.
			</p>

			<div v-for="(column, index) in (form.columns ?? [])" :key="column.name" class="chart-column-card">
				<div class="d-flex align-items-center gap-2">
					<input :id="'dataviz-col-' + column.name" v-model="column.visible"
						class="form-check-input mt-0" type="checkbox"
						:disabled="column.visible && visibleColumnCount <= 1">
					<label :for="'dataviz-col-' + column.name" class="form-check-label fw-semibold text-truncate">
						{{ column.label }}
					</label>
					<span class="badge text-bg-light">{{ column.type }}</span>
					<div class="ms-auto d-flex align-items-center gap-1">
						<button type="button" class="btn btn-link btn-sm p-0"
							:disabled="index === 0" title="Monter la colonne"
							aria-label="Monter la colonne" @click="moveColumn(index, -1)">
							<i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
						</button>
						<button type="button" class="btn btn-link btn-sm p-0"
							:disabled="index >= form.columns.length - 1" title="Descendre la colonne"
							aria-label="Descendre la colonne" @click="moveColumn(index, 1)">
							<i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
						</button>
						<button type="button" class="btn btn-link btn-sm text-nowrap"
							@click="toggleColumn(column.name)">
							{{ expandedColumns[column.name] ? 'Fermer' : 'Réglages' }}
						</button>
					</div>
				</div>

				<div v-if="expandedColumns[column.name]" class="row g-2 mt-1">
					<div class="col-6">
						<label class="form-label">Alignement</label>
						<select v-model="column.align" class="form-select form-select-sm">
							<option value="left">Gauche</option>
							<option value="right">Droite</option>
						</select>
					</div>
					<div class="col-6">
						<label class="form-label">Style</label>
						<select v-model="column.format" class="form-select form-select-sm"
							@change="formatChanged(column)">
							<option v-for="format in columnFormats(column)" :key="format.value"
								:value="format.value">{{ format.label }}</option>
						</select>
					</div>

					<template v-if="isNumericFormat(column.format)">
						<div class="col-4">
							<label class="form-label">Décimales</label>
							<input v-model.number="column.decimals" type="number" min="0" max="6"
								class="form-control form-control-sm">
						</div>
						<div class="col-4">
							<label class="form-label">Préfixe</label>
							<input v-model="column.prefix" maxlength="10" class="form-control form-control-sm"
								placeholder="€">
						</div>
						<div class="col-4">
							<label class="form-label">Suffixe</label>
							<input v-model="column.suffix" maxlength="10" class="form-control form-control-sm"
								placeholder="%">
						</div>
					</template>

					<div v-if="supportsBar(column)" class="col-6">
						<div class="form-check mt-4">
							<input :id="'dataviz-bar-' + column.name" v-model="column.bar"
								class="form-check-input" type="checkbox">
							<label class="form-check-label" :for="'dataviz-bar-' + column.name">Mini barre</label>
						</div>
					</div>
					<div v-if="column.bar" class="col-6">
						<label class="form-label">Maximum de la barre</label>
						<input v-model.number="column.bar_max" type="number" min="0" step="any"
							class="form-control form-control-sm" placeholder="Auto">
					</div>

					<div v-if="column.type === 'date' || column.type === 'datetime'" class="col-6">
						<label class="form-label">Format de date</label>
						<select v-model="column.date_format" class="form-select form-select-sm"
							:disabled="column.format !== 'date'">
							<option v-for="format in dateFormats" :key="format.value"
								:value="format.value">{{ format.label }}</option>
						</select>
					</div>
				</div>
			</div>
		</div>

		<div v-else>

		<div class="d-flex align-items-center mt-4 mb-2">
			<h3 class="h6 mb-0">Métriques</h3>
			<button type="button" class="btn btn-outline-secondary btn-sm ms-auto"
				:disabled="!canAddMetric" @click="addMetric">
				<i class="fa-solid fa-plus me-1"></i>Ajouter
			</button>
		</div>

		<div v-for="(metric, index) in form.metrics" :key="'metric-' + index" class="chart-metric-card">
			<div class="row g-2">
				<div class="col-12">
					<label class="form-label">Colonne</label>
					<select v-model="metric.column" class="form-select form-select-sm"
						:disabled="metric.aggregation === 'count'" @change="metricColumnChanged(metric)">
						<option v-for="column in metricColumnOptions(metric)" :key="column.name"
							:value="column.name">{{ column.label }}</option>
					</select>
				</div>
				<div class="col-12">
					<label class="form-label">Agrégation</label>
					<select v-model="metric.aggregation" class="form-select form-select-sm"
						@change="metricColumnChanged(metric)">
						<option v-for="aggregation in availableAggregations" :key="aggregation.value"
							:value="aggregation.value">{{ aggregation.label }}</option>
					</select>
				</div>
				<div class="col-12">
					<label class="form-label">Libellé</label>
					<input v-model="metric.label" class="form-control form-control-sm"
						maxlength="100" placeholder="Automatique">
				</div>
				<div class="col-12 text-end">
					<button type="button" class="btn btn-outline-danger btn-sm"
						:disabled="form.metrics.length <= 1" @click="removeMetric(index)">Retirer</button>
				</div>
			</div>
		</div>

		</div>

		<template v-if="datasetParameters.length">
			<h3 class="h6 mt-4">Paramètres du dataset</h3>
			<div class="row g-2">
				<div v-for="parameter in datasetParameters" :key="parameter.name" class="col-12">
					<label class="form-label">{{ parameter.label }}</label>
					<select v-if="parameter.type === 'boolean'" v-model="form.parameters[parameter.name]"
						class="form-select form-select-sm">
						<option value="">Non renseigné</option>
						<option value="1">Oui</option>
						<option value="0">Non</option>
					</select>
					<select v-else-if="parameter.type === 'select'" v-model="form.parameters[parameter.name]"
						class="form-select form-select-sm">
						<option value="">Non renseigné</option>
						<option v-for="choice in parameter.choices" :key="choice.value"
							:value="choice.value">{{ choice.label }}</option>
					</select>
					<input v-else-if="parameter.type === 'date'" v-model="form.parameters[parameter.name]"
						type="date" class="form-control form-control-sm">
					<input v-else-if="parameter.type === 'datetime'" v-model="form.parameters[parameter.name]"
						type="datetime-local" class="form-control form-control-sm">
					<input v-else-if="parameter.type === 'number'" v-model="form.parameters[parameter.name]"
						type="number" class="form-control form-control-sm">
					<input v-else v-model="form.parameters[parameter.name]" class="form-control form-control-sm"
						:placeholder="parameter.type === 'list' ? 'a, b' : ''">
				</div>
			</div>
		</template>
	</div>
</template>

<script>
export default {
	props: {
		form: { type: Object, required: true },
		columns: { type: Array, default: () => [] },
		datasetParameters: { type: Array, default: () => [] },
		availableAggregations: { type: Array, default: () => [] },
		isAggregateDataset: { type: Boolean, default: false },
		isTemporalDimension: { type: Boolean, default: false },
	},
	data() {
		return {
			expandedColumns: {},
			maxDimensions: 3,
			newDimension: '',
			dateFormats: [
				{ value: 'DD/MM/YYYY', label: '31/12/2026' },
				{ value: 'DD/MM/YYYY HH:mm', label: '31/12/2026 23:59' },
				{ value: 'YYYY-MM-DD', label: '2026-12-31' },
				{ value: 'YYYY-MM-DD HH:mm', label: '2026-12-31 23:59' },
				{ value: 'HH:mm', label: '23:59' },
			],
		}
	},
	computed: {
		isRawTable() {
			return this.form.type === 'table' && !this.form.dimensions.length
		},
		// Les colonnes déjà choisies ne sont plus proposées une seconde fois.
		availableDimensions() {
			return this.columns.filter(column => !this.form.dimensions.includes(column.name))
		},
		visibleColumnCount() {
			return (this.form.columns ?? []).filter(column => column.visible !== false).length
		},
		canAddMetric() {
			return !this.isRawTable
				&& this.form.metrics.length < 6
				&& this.form.type !== 'number'
				&& this.form.type !== 'pie'
		},
	},
	methods: {
		columnByName(name) {
			return this.columns.find(column => column.name === name) ?? null
		},
		columnLabel(name) {
			return this.columnByName(name)?.label ?? name
		},
		columnType(name) {
			return this.columnByName(name)?.type ?? ''
		},
		addDimension() {
			const name = this.newDimension
			this.newDimension = ''

			if (!name || this.form.dimensions.length >= this.maxDimensions || this.form.dimensions.includes(name)) return

			this.form.dimensions.push(name)
		},
		removeDimension(index) {
			this.form.dimensions.splice(index, 1)
		},
		moveDimension(index, offset) {
			const dimensions = this.form.dimensions
			const target = index + offset

			if (target < 0 || target >= dimensions.length) return

			;[dimensions[index], dimensions[target]] = [dimensions[target], dimensions[index]]
		},
		addMetric() {
			if (!this.canAddMetric) return
			this.form.metrics.push(this.isAggregateDataset
				? { column: this.columns[0]?.name ?? '', aggregation: 'none', label: '' }
				: { column: '*', aggregation: 'count', label: '' })
		},
		removeMetric(index) {
			if (this.form.metrics.length <= 1) return
			this.form.metrics.splice(index, 1)
		},
		metricColumnOptions(metric) {
			if (metric.aggregation === 'count') return [{ name: '*', label: 'Toutes les lignes' }]
			if (metric.aggregation === 'sum' || metric.aggregation === 'avg') {
				return this.columns.filter(column => column.type === 'number')
			}
			return this.columns
		},
		toggleColumn(name) {
			this.expandedColumns[name] = !this.expandedColumns[name]
		},
		moveColumn(index, offset) {
			const columns = this.form.columns ?? []
			const target = index + offset

			if (target < 0 || target >= columns.length) return

			;[columns[index], columns[target]] = [columns[target], columns[index]]
		},
		columnFormats(column) {
			if (column.type === 'number') {
				return [
					{ value: 'text', label: 'Texte brut' },
					{ value: 'number', label: 'Nombre' },
					{ value: 'percent', label: 'Pourcentage' },
					{ value: 'scientific', label: 'Scientifique' },
					{ value: 'currency', label: 'Devise' },
					{ value: 'duration', label: 'Durée (secondes)' },
				]
			}

			if (column.type === 'date' || column.type === 'datetime') {
				return [
					{ value: 'date', label: 'Date' },
					{ value: 'text', label: 'Texte brut' },
				]
			}

			return [{ value: 'text', label: 'Texte brut' }]
		},
		isNumericFormat(format) {
			return ['number', 'percent', 'scientific', 'currency'].includes(format)
		},
		supportsBar(column) {
			return column.type === 'number'
				&& ['number', 'percent', 'currency'].includes(column.format)
		},
		formatChanged(column) {
			if (!this.supportsBar(column)) {
				column.bar = false
				column.bar_max = null
			}

			if (column.format === 'date' && !column.date_format) {
				column.date_format = column.type === 'datetime' ? 'DD/MM/YYYY HH:mm' : 'DD/MM/YYYY'
			}
		},
		metricColumnChanged(metric) {
			if (metric.aggregation === 'count') {
				metric.column = '*'
				return
			}

			const options = this.metricColumnOptions(metric)
			if (!options.some(option => option.name === metric.column)) {
				metric.column = options[0]?.name ?? ''
			}
		},
	},
}
</script>

<style scoped>
.chart-metric-card,
.chart-column-card,
.chart-dimension-card {
	padding: .75rem;
	margin-bottom: .75rem;
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .5rem;
	background: var(--bs-tertiary-bg, #f8f9fb);
}

.chart-dimension-card {
	display: flex;
	align-items: center;
	gap: .5rem;
	padding: .4rem .6rem;
	margin-bottom: .35rem;
}

.chart-metric-card .form-label,
.chart-column-card .form-label,
.form-label {
	font-size: .82rem;
	margin-bottom: .25rem;
}
</style>
