<template>
	<section>
		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
			<p class="text-body-secondary mb-0">Accès payants accordés par commande. Une commande ne se supprime pas : elle change de statut.</p>
			<button v-if="canManage" type="button" class="btn btn-primary btn-sm" :disabled="busy" @click="create">+ Nouvelle commande</button>
		</div>

		<div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
		<div v-if="success" class="alert alert-success" role="status">{{ success }}</div>

		<div class="lms-filters card mb-3">
			<div class="card-body d-flex flex-wrap align-items-end gap-3 py-2">
				<div><label class="form-label small mb-1" for="lms-order-status">Statut</label>
					<select id="lms-order-status" v-model="filters.status" class="form-select form-select-sm">
						<option value="">Tous</option>
						<option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
					</select></div>
				<div><label class="form-label small mb-1" for="lms-order-course">Cours</label>
					<select id="lms-order-course" v-model="filters.course" class="form-select form-select-sm">
						<option value="">Tous</option>
						<option v-for="course in store.courses" :key="course.id" :value="String(course.id)">{{ localized(course.title) }}</option>
					</select></div>
				<button type="button" class="btn btn-outline-secondary btn-sm" @click="filters = { status: '', course: '' }">Effacer</button>
			</div>
		</div>

		<div v-if="loading && !rows.length" class="py-3"><spinner /></div>
		<div v-else-if="!rows.length" class="text-body-secondary py-3">Aucune commande.</div>
		<div v-else class="table-responsive">
			<table class="table align-middle">
				<thead><tr>
					<th scope="col">Date</th><th scope="col">Compte</th><th scope="col">Cours</th>
					<th scope="col">Montant</th><th scope="col">Statut</th><th scope="col">Note</th><th scope="col"></th>
				</tr></thead>
				<tbody>
					<tr v-for="order in rows" :key="order.id">
						<td class="small">{{ order.created }}</td>
						<td><div>{{ order.accountName || '—' }}</div><div class="small text-body-secondary">{{ order.accountEmail }}</div></td>
						<td>{{ order.courseTitle }}</td>
						<td>{{ formatAmount(order) }}</td>
						<td>
							<select v-if="canManage" class="form-select form-select-sm" :value="order.status" :disabled="busy" @change="changeStatus(order, $event.target.value)">
								<option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
							</select>
							<span v-else>{{ statusLabels[order.status] }}</span>
						</td>
						<td class="small">{{ order.note || '—' }}</td>
						<td class="small text-body-secondary">{{ order.status === 'paid' ? 'Accès permanent' : '' }}</td>
					</tr>
				</tbody>
			</table>
		</div>

		<modal :visible="editorOpen" width="640px" :closable="!busy" @close="editorOpen = false">
			<template #header><h3 class="h5 mb-0">Nouvelle commande</h3></template>
			<template #body>
				<form @submit.prevent="save">
					<div class="mb-3">
						<label class="form-label" for="lms-order-form-account">Compte (identifiant ou e-mail)</label>
						<input id="lms-order-form-account" v-model.trim="form.account" class="form-control" required>
						<small class="form-text">Seul un compte existant ouvre un accès.</small>
					</div>
					<div class="mb-3">
						<label class="form-label" for="lms-order-form-course">Cours</label>
						<select id="lms-order-form-course" v-model.number="form.courseId" class="form-select" required @change="applyCoursePrice">
							<option :value="null">Choisir un cours</option>
							<option v-for="course in store.courses" :key="course.id" :value="course.id">{{ localized(course.title) }}</option>
						</select>
					</div>
					<div class="row g-3 mb-3">
						<div class="col-6">
							<label class="form-label" for="lms-order-form-amount">Montant</label>
							<input id="lms-order-form-amount" v-model.number="form.amount" class="form-control" type="number" min="0" step="0.01">
						</div>
						<div class="col-6">
							<label class="form-label" for="lms-order-form-status">Statut</label>
							<select id="lms-order-form-status" v-model="form.status" class="form-select">
								<option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
							</select>
						</div>
					</div>
					<div class="mb-3">
						<label class="form-label" for="lms-order-form-note">Note</label>
						<textarea id="lms-order-form-note" v-model="form.note" class="form-control" rows="3"></textarea>
					</div>
					<div class="d-flex gap-2">
						<button type="submit" class="btn btn-primary ctrl-s" :disabled="busy">
							<span v-if="busy" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />Enregistrer
						</button>
						<button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="editorOpen = false">Fermer</button>
					</div>
				</form>
			</template>
		</modal>
	</section>
</template>

<script>
import { Modal, Spinner, useUi } from '@tycms/api/v1'

export default {
	components: { modal: Modal, spinner: Spinner },
	setup() {
		return { ui: useUi() }
	},
	data: () => ({
		filters: { status: '', course: '' },
		form: { account: '', courseId: null, amount: 0, status: 'paid', note: '' },
		editorOpen: false,
		rows: [],
		loading: false,
		error: '',
		success: '',
		statusLabels: { pending: 'En attente', paid: 'Payée', refunded: 'Remboursée', canceled: 'Annulée' },
	}),
	computed: {
		store() { return this.ui.stores.useAdminLmsStore() },
		busy() { return this.store.busy },
		canManage() { return this.store.canManageOrders },
	},
	async mounted() {
		if (this.store.spaceId === null) await this.store.load()
		await this.load()
	},
	watch: {
		'filters.status'() { this.load() },
		'filters.course'() { this.load() },
	},
	methods: {
		localized(value) {
			if (typeof value === 'string') return value
			if (!value || typeof value !== 'object') return ''
			const locale = this.store.locales?.[0] ?? 'fr'
			return value[locale] || Object.values(value)[0] || ''
		},
		formatAmount(order) {
			const amount = Number(order.amount).toFixed(2).replace('.', ',')
			return order.currency === 'EUR' ? `${amount} €` : `${amount} ${order.currency}`
		},
		async load() {
			this.loading = true
			this.error = ''
			try {
				const query = new URLSearchParams()
				if (this.filters.status) query.set('status', this.filters.status)
				if (this.filters.course) query.set('course_id', this.filters.course)
				const suffix = query.toString() ? `?${query.toString()}` : ''
				const response = await this.ui.api.get(`/administrator/api/lms/orders/list${suffix}`)
				// L'API renvoie une liste enveloppée pour garder un objet JSON.
				if (typeof response?.message === 'string' && response.message !== '' && !Array.isArray(response?.items)) {
					throw new Error(response.message)
				}
				this.rows = Array.isArray(response?.items) ? response.items : []
			} catch (exception) {
				this.error = exception?.response?.data?.message ?? 'Les commandes n’ont pas pu être chargées.'
			} finally {
				this.loading = false
			}
		},
		create() {
			this.form = { account: '', courseId: null, amount: 0, status: 'paid', note: '' }
			this.success = ''
			this.editorOpen = true
		},
		applyCoursePrice() {
			const course = this.store.courses.find((item) => item.id === this.form.courseId)
			if (course) this.form.amount = Number(course.price)
		},
		async save() {
			this.error = ''
			try {
				await this.ui.api.post('/administrator/api/lms/orders/create', { data: this.form })
				this.success = 'Commande enregistrée.'
				this.editorOpen = false
				await this.load()
			} catch (exception) {
				this.error = exception?.response?.data?.message ?? 'La commande n’a pas pu être enregistrée.'
			}
		},
		async changeStatus(order, status) {
			this.error = ''
			try {
				await this.ui.api.post('/administrator/api/lms/orders/status', { id: order.id, status })
				this.success = 'Statut mis à jour.'
				await this.load()
			} catch (exception) {
				this.error = exception?.response?.data?.message ?? 'Le statut n’a pas pu être modifié.'
				await this.load()
			}
		},
	},
}
</script>
