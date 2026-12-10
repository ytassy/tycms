<template>
	<div>
		<h2 class="h5 mb-3">Général</h2>

		<div class="mb-3">
			<label class="form-label" for="dashboard-title">Titre</label>
			<input id="dashboard-title" v-model="form.title" class="form-control" maxlength="255">
		</div>

		<div class="mb-3">
			<label class="form-label" for="dashboard-description">Description</label>
			<textarea id="dashboard-description" v-model="form.description" class="form-control"
				rows="3" maxlength="2000"></textarea>
		</div>

		<div class="mb-3">
			<label class="form-label" for="dashboard-status">Statut</label>
			<select id="dashboard-status" v-model.number="form.status" class="form-select">
				<option :value="1">Publié</option>
				<option :value="0">Non publié</option>
				<option :value="-1">Archivé</option>
				<option :value="-2">Corbeille</option>
			</select>
			<div class="form-text">
				Un dashboard doit être publié pour être affiché dans une page publique.
			</div>
		</div>

		<div class="mb-2">
			<label class="form-label" for="dashboard-role">Rôle requis pour la consultation</label>
			<select id="dashboard-role" v-model="form.required_role_id" class="form-select">
				<option :value="null">Tous les comptes autorisés</option>
				<option v-for="role in roles" :key="role.id" :value="role.id">
					{{ role.name }}<template v-if="role.space_title"> · {{ role.space_title }}</template>
				</option>
			</select>
			<div class="form-text">
				Le contrôle est effectué par le serveur à chaque lecture. ROOT et les éditeurs
				peuvent prévisualiser hors rôle.
			</div>
			<div v-if="form.required_role_id === null || form.required_role_id === 1"
				class="alert alert-danger py-2 px-3 mt-2 mb-0 small" role="alert">
				<i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
				Ce dashboard sera accessible en public dès qu’il est publié :
				{{ form.required_role_id === 1 ? 'le rôle Invité ne filtre personne.' : 'aucun rôle requis.' }}
				Définissez un rôle pour réserver son accès.
			</div>
		</div>
	</div>
</template>

<script>
export default {
	props: {
		form: { type: Object, required: true },
		roles: { type: Array, default: () => [] },
	},
}
</script>
