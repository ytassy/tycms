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
