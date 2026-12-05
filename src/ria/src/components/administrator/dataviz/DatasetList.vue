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

		<div class="card">
			<div class="table-responsive">
				<table class="table align-middle mb-0">
					<thead>
						<tr>
							<th>Dataset</th>
							<th>Origine</th>
							<th>Mode</th>
							<th>Colonnes</th>
							<th>Paramètres</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="dataset in directory.datasets" :key="dataset.id">
							<td>
								<div class="fw-semibold">{{ dataset.label }}</div>
								<div v-if="dataset.description" class="small text-body-secondary">{{ dataset.description }}</div>
								<code class="small">{{ dataset.id }}</code>
							</td>
							<td>
								<span class="badge" :class="dataset.origin === 'sql' ? 'text-bg-warning' : 'text-bg-secondary'">
									{{ dataset.origin === 'sql' ? 'SQL' : 'Code' }}
								</span>
							</td>
							<td class="text-nowrap">{{ dataset.mode === 'aggregate' ? 'Agrégé' : 'Détail' }}</td>
							<td>{{ dataset.columns?.length ?? 0 }}</td>
							<td>
								<span v-if="!dataset.parameters?.length" class="text-body-secondary">—</span>
								<span v-for="parameter in dataset.parameters" :key="parameter.name"
									class="badge text-bg-light me-1 mb-1">
									{{ parameter.label }}
									<span class="text-body-secondary">({{ parameter.type }}{{ parameter.required ? ', requis' : '' }})</span>
								</span>
							</td>
							<td class="text-end">
								<button v-if="dataset.origin === 'sql' && directory.can_sql" type="button"
									class="btn btn-outline-primary btn-sm text-nowrap" @click="$emit('edit', dataset)">
									Modifier
								</button>
							</td>
						</tr>
						<tr v-if="!directory.datasets.length">
							<td colspan="6" class="text-body-secondary">Aucun dataset disponible dans ce Space.</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
	</div>
</template>

<script>
export default {
	props: {
		directory: { type: Object, required: true },
	},
	emits: ['create', 'edit'],
}
</script>
