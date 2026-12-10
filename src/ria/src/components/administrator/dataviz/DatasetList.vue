<template>
	<div>
		<div class="d-flex align-items-center gap-2 flex-wrap mb-3">
			<div>
				<h2 class="h4 mb-1">Datasets</h2>
				<p class="text-body-secondary mb-0">
					Les datasets de code sont en lecture seule. Un dataset SQL est stocké dans le Space courant.
				</p>
			</div>
			<button v-if="directory.can_sql" type="button" class="btn btn-primary ms-auto"
				:disabled="!directory.sql_token_configured" @click="$emit('create')">
				<i class="fa-solid fa-plus me-1"></i>Nouveau dataset SQL
			</button>
		</div>

		<div v-if="directory.can_sql && !directory.sql_token_configured" class="alert alert-warning">
			L’éditeur SQL est désactivé : renseignez <code>dataviz_sql_token</code> dans
			<code>configuration.php</code>, puis rechargez cette page.
		</div>

		<data-table :fields="fields" :items="directory.datasets" :pagination-enabled="true"
			:row-hover="true" :clickable-row="true" table-class="align-middle w-auto"
			item-key-property-name="id" @click:row="openDataset">
			<template #cell_label="{ item }">
				<div class="fw-semibold">{{ item.label }}</div>
				<div v-if="item.description" class="small text-body-secondary">{{ item.description }}</div>
				<code class="small">{{ item.id }}</code>
			</template>
			<template #cell_origin="{ item }">
				<span class="badge" :class="item.origin === 'sql' ? 'text-bg-warning' : 'text-bg-secondary'">
					{{ item.origin === 'sql' ? 'SQL' : 'Code' }}
				</span>
			</template>
			<template #cell_mode="{ item }">
				<span class="text-nowrap">{{ item.mode === 'aggregate' ? 'Agrégé' : 'Détail' }}</span>
			</template>
			<template #cell_columns="{ item }">{{ item.columns?.length ?? 0 }}</template>
			<template #cell_parameters="{ item }">
				<span v-if="!item.parameters?.length" class="text-body-secondary">—</span>
				<span v-for="parameter in item.parameters" :key="parameter.name"
					class="badge text-bg-light me-1 mb-1">
					{{ parameter.label }}
					<span class="text-body-secondary">({{ parameter.type }}{{ parameter.required ? ', requis' : '' }})</span>
				</span>
			</template>
			<template #cell_actions="{ item }">
				<button v-if="item.origin === 'sql' && directory.can_sql" type="button"
					class="btn btn-outline-primary btn-sm text-nowrap" @click.stop="$emit('edit', item)">
					Modifier
				</button>
			</template>
			<template #empty>Aucun dataset disponible dans ce Space.</template>
		</data-table>
	</div>
</template>

<script>
export default {
	props: {
		directory: { type: Object, required: true },
	},
	emits: ['create', 'edit'],
	data() {
		return {
			fields: [
				{ key: 'label', label: 'Dataset', sortable: true },
				{ key: 'origin', label: 'Origine' },
				{ key: 'mode', label: 'Mode' },
				{ key: 'columns', label: 'Colonnes' },
				{ key: 'parameters', label: 'Paramètres' },
				{ key: 'actions', label: '', class: 'text-end' },
			],
		}
	},
	methods: {
		openDataset(dataset) {
			// Les datasets de code n'ont pas d'éditeur : afficher une explication
			// plutôt que de laisser un clic sans effet.
			if (dataset.origin !== 'sql') {
				this.showModaleInfo(
					`Le dataset « ${dataset.label} » est fourni par le code d’une extension. `
					+ 'Il est en lecture seule et se modifie dans le code, pas depuis cet écran.',
				)
				return
			}

			this.$emit('edit', dataset)
		},
	},
}
</script>
