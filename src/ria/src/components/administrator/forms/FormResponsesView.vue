<template>
	<section class="form-responses-view">
		<header class="d-flex flex-wrap align-items-start gap-2 mb-3">
			<div class="flex-grow-1">
				<h1 class="h3 mb-1">Réponses — {{ formTitle }}</h1>
				<div class="small text-body-secondary">
					Lecture, modification et suppression selon vos droits.
				</div>
			</div>
			<button v-if="formData?.can_edit" type="button" class="btn btn-outline-primary"
				@click="editForm">Éditer le formulaire</button>
			<button type="button" class="btn btn-outline-secondary esc" :disabled="saving || deleting"
				@click="$emit('close')">Retour aux formulaires</button>
		</header>

		<div v-if="error" class="alert alert-danger py-2" role="alert">{{ error }}</div>

		<div class="row g-3">
			<div class="col-lg-5">
				<div class="card">
					<div class="card-body">
						<div class="row g-2 align-items-end mb-2">
							<div class="col-6">
								<label class="form-label small mb-1" for="response-status-filter">Statut</label>
								<select id="response-status-filter" v-model="status" class="form-select form-select-sm"
									@change="applyFilters">
									<option value="">Tous</option>
									<option value="draft">Brouillons</option>
									<option value="submitted">Soumises</option>
								</select>
							</div>
							<div class="col-6">
								<label class="form-label small mb-1">Période</label>
								<div class="d-flex gap-1">
									<input v-model="dateFrom" type="date" class="form-control form-control-sm"
										aria-label="Du" @change="applyFilters">
									<input v-model="dateTo" type="date" class="form-control form-control-sm"
										aria-label="Au" @change="applyFilters">
								</div>
							</div>
						</div>

						<div class="small text-body-secondary mb-2">
							{{ total }} réponse{{ total > 1 ? 's' : '' }} · page {{ page }} / {{ pageCount }}
						</div>

						<div v-if="loading" class="py-3"><spinner /></div>

						<div v-else-if="items.length === 0" class="alert alert-info py-2">
							Aucune réponse ne correspond aux filtres.
						</div>

						<div v-else class="table-responsive">
							<table class="table table-sm table-hover align-middle">
								<caption class="visually-hidden">Réponses du formulaire</caption>
								<thead>
									<tr>
										<th scope="col">#</th>
										<th scope="col">Statut</th>
										<th scope="col">Version</th>
										<th scope="col">Date</th>
										<th scope="col">Répondant</th>
									</tr>
								</thead>
								<tbody>
									<tr v-for="item in items" :key="item.id"
										:class="{ 'table-active': selected?.response?.id === item.id }"
										tabindex="0" :aria-label="`Ouvrir la réponse numéro ${item.id}`"
										style="cursor: pointer" @click="openResponse(item)"
										@keydown.enter.prevent="openResponse(item)"
										@keydown.space.prevent="openResponse(item)">
										<td>{{ item.id }}</td>
										<td>
											<span class="badge" :class="item.status === 'submitted' ? 'text-bg-success' : 'text-bg-secondary'">
												{{ item.status === 'submitted' ? 'Soumise' : 'Brouillon' }}
											</span>
										</td>
										<td>v{{ item.version_number ?? item.version_id }}</td>
										<td class="text-nowrap">{{ formatDate(item.submitted_at || item.created) }}</td>
										<td>{{ item.respondent_name }}</td>
									</tr>
								</tbody>
							</table>
						</div>

						<div class="d-flex justify-content-between align-items-center">
							<button type="button" class="btn btn-sm btn-outline-secondary" :disabled="page <= 1 || loading"
								@click="changePage(-1)">Précédent</button>
							<button type="button" class="btn btn-sm btn-outline-secondary"
								:disabled="page >= pageCount || loading" @click="changePage(1)">Suivant</button>
						</div>
					</div>
				</div>
			</div>

			<div class="col-lg-7">
				<div v-if="detailLoading" class="py-3"><spinner /></div>

				<div v-else-if="!selected" class="alert alert-secondary py-3">
					Sélectionnez une réponse pour afficher son détail.
				</div>

				<div v-else class="card">
					<div class="card-body">
						<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
							<div>
								<h2 class="h5 mb-0">Réponse #{{ selected.response.id }}</h2>
								<div class="small text-body-secondary">
									{{ selected.response.status === 'submitted' ? 'Soumise' : 'Brouillon' }}
									· version {{ selected.response.version_number }}
									· {{ selected.response.respondent_name }}
								</div>
							</div>
							<div class="d-flex gap-2">
								<button v-if="editing" type="button" class="btn btn-sm btn-primary"
									:disabled="saving" @click="save">Enregistrer</button>
								<button v-if="!editing && selected.permissions.edit" type="button"
									class="btn btn-sm btn-primary" @click="startEdit">Modifier</button>
								<button v-if="editing" type="button" class="btn btn-sm btn-outline-secondary"
									:disabled="saving" @click="cancelEdit">Annuler</button>
								<button v-if="!editing && selected.permissions.delete" type="button"
									class="btn btn-sm btn-outline-danger" :disabled="deleting" @click="remove">
									Supprimer
								</button>
							</div>
						</div>

						<div v-if="selected.evaluation" class="alert alert-info py-2 small">
							Une évaluation est enregistrée (algorithme {{ selected.evaluation_algorithm_version }}).
							Son affichage détaillé sera livré avec le lot Évaluation.
						</div>

						<UserFormRenderer v-if="editing" :content="selected.content" v-model="editAnswers" mode="edit"
							:errors="editErrors" :busy="saving" submit-override-label="Enregistrer"
							:validate-required="selected.response.status !== 'draft'" :show-captcha="false"
							:locale="locale" @submit="save" />

						<template v-else>
							<div class="mb-3 small">
								<div><strong>Créée :</strong> {{ formatDate(selected.response.created) }}</div>
								<div v-if="selected.response.submitted_at">
									<strong>Soumise :</strong> {{ formatDate(selected.response.submitted_at) }}
								</div>
								<div v-if="selected.response.updated">
									<strong>Modifiée :</strong> {{ formatDate(selected.response.updated) }}
								</div>
								<div v-if="selected.binding">
									<strong>Hôte :</strong>
									{{ selected.binding.owner_extension }} / {{ selected.binding.owner_type }} —
									<code>{{ selected.binding.owner_id }}</code>
								</div>
							</div>

							<div class="table-responsive">
								<table class="table table-sm align-middle">
									<caption class="visually-hidden">Détail de la réponse</caption>
									<thead>
										<tr>
											<th scope="col">Question</th>
											<th scope="col">Réponse</th>
										</tr>
									</thead>
									<tbody>
										<tr v-for="answer in selected.answers" :key="answer.question_id">
											<td class="text-break">{{ answer.label || answer.question_id }}</td>
											<td class="text-break">
												<span v-if="answer.value === null || answer.display === ''"
													class="text-body-secondary">—</span>
												<div v-else-if="answer.is_html" v-html="safeHtml(answer.display)"></div>
												<span v-else>{{ answer.display }}</span>
											</td>
										</tr>
									</tbody>
								</table>
							</div>
						</template>
					</div>
				</div>
			</div>
		</div>
	</section>
</template>

<script>
import DOMPurify from 'dompurify'
import UserFormRenderer from '../../features/form/UserFormRenderer.vue'

export default {
	name: 'FormResponsesView',
	components: { UserFormRenderer },
	props: {
		formId: { type: Number, required: true },
		initialForm: { type: Object, default: null },
	},
	emits: ['close'],
	data() {
		return {
			formData: this.initialForm,
			items: [],
			total: 0,
			page: 1,
			perPage: 20,
			status: '',
			dateFrom: '',
			dateTo: '',
			loading: false,
			detailLoading: false,
			error: '',
			selected: null,
			editing: false,
			editAnswers: {},
			editErrors: {},
			saving: false,
			deleting: false,
		}
	},
	computed: {
		locale() { return this.formData?.default_locale || 'fr' },
		pageCount() { return Math.max(1, Math.ceil(this.total / this.perPage)) },
		formTitle() { return this.formData?.admin_title || `Formulaire #${this.formId}` },
	},
	watch: {
		formId: {
			immediate: true,
			handler() {
				this.items = []
				this.total = 0
				this.page = 1
				this.selected = null
				this.editing = false
				this.load()
			},
		},
	},
	methods: {
		async load() {
			if (!this.formId) return
			this.loading = true
			this.error = ''
			try {
				const response = await this.api.get(`/administrator/api/forms/${this.formId}/responses`, {
					status: this.status || undefined,
					dateFrom: this.dateFrom || undefined,
					dateTo: this.dateTo || undefined,
					page: this.page,
					perPage: this.perPage,
				})
				this.formData = response?.form ?? this.formData
				this.items = Array.isArray(response?.items) ? response.items : []
				this.total = Number(response?.total) || 0
				this.page = Number(response?.page) || 1
			} catch (exception) {
				this.error = exception.response?.data?.message || 'Impossible de charger les réponses.'
			} finally {
				this.loading = false
			}
		},
		applyFilters() {
			this.page = 1
			this.load()
		},
		changePage(delta) {
			const next = this.page + delta
			if (next < 1 || next > this.pageCount) return
			this.page = next
			this.load()
		},
		async openResponse(item) {
			this.detailLoading = true
			this.error = ''
			try {
				const response = await this.api.get(`/administrator/api/form-responses/${item.id}`)
				this.selected = response
				this.editing = false
				this.editErrors = {}
				this.editAnswers = { ...(response.initial_answers ?? {}) }
			} catch (exception) {
				this.error = exception.response?.data?.message || 'Impossible de charger cette réponse.'
			} finally {
				this.detailLoading = false
			}
		},
		startEdit() {
			this.editAnswers = { ...(this.selected?.initial_answers ?? {}) }
			this.editErrors = {}
			this.editing = true
		},
		cancelEdit() {
			this.editing = false
			this.editErrors = {}
		},
		async save() {
			if (!this.selected?.response?.id || this.saving) return
			this.saving = true
			this.error = ''
			try {
				const response = await this.api.post(
					`/administrator/api/form-responses/${this.selected.response.id}`,
					{ answers: JSON.stringify(this.editAnswers) },
				)

				if (!response?.saved) {
					this.editErrors = response?.errors ?? {}
					this.error = response?.message || 'La modification n’a pas abouti.'
					return
				}

				this.selected = response.response
				this.editing = false
				this.editErrors = {}
				await this.load()
			} catch (exception) {
				const data = exception.response?.data
				this.editErrors = data?.errors ?? {}
				this.error = data?.message || 'La modification a échoué.'
			} finally {
				this.saving = false
			}
		},
		async remove() {
			if (!this.selected?.response?.id || this.deleting) return
			if (!await this.askYesNoAsync(`Supprimer définitivement la réponse #${this.selected.response.id} ?`)) return

			this.deleting = true
			this.error = ''
			try {
				await this.api.post(`/administrator/api/form-responses/${this.selected.response.id}/delete`, {})
				this.selected = null
				this.editing = false
				await this.load()
			} catch (exception) {
				this.error = exception.response?.data?.message || 'La suppression a échoué.'
			} finally {
				this.deleting = false
			}
		},
		async canLeave() {
			return !this.editing || await this.askYesNoAsync('Quitter sans enregistrer cette réponse ?')
		},
		editForm() {
			this.$router.push({ name: 'admin-form-edit', params: { formId: this.formId } })
		},
		formatDate(value) {
			return value ? this.$date(value, 'DD/MM/YYYY HH:mm') : ''
		},
		safeHtml(value) {
			return DOMPurify.sanitize(String(value ?? ''))
		},
	},
}
</script>

<style scoped>
.form-responses-view {
	min-height: calc(100vh - 130px);
}
</style>
