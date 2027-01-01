<template>
	<section>
		<template v-if="!editorOpen">
		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
			<div>
				<p class="text-body-secondary mb-0">Les topics regroupent les leçons d’un cours.</p>
			</div>
			<button v-if="store.canEdit" type="button" class="btn btn-primary btn-sm" :disabled="store.busy" @click="create">+ Nouveau topic</button>
		</div>

		<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>
		<div v-if="success" class="alert alert-success" role="status">{{ success }}</div>

		<div class="lms-filters card mb-3">
			<div class="card-body d-flex flex-wrap align-items-end gap-3 py-2">
				<div><label class="form-label small mb-1" for="lms-topic-search">Recherche</label><input id="lms-topic-search" v-model.trim="filters.search" class="form-control form-control-sm" type="search" placeholder="Titre"></div>
				<div><label class="form-label small mb-1" for="lms-topic-status">Statut</label><select id="lms-topic-status" v-model="filters.status" class="form-select form-select-sm"><option value="">Tous</option><option value="1">Publié</option><option value="0">Dépublié</option><option value="trash">Corbeille</option></select></div>
				<div><label class="form-label small mb-1" for="lms-topic-course">Cours</label><select id="lms-topic-course" v-model="filters.course" class="form-select form-select-sm"><option value="">Tous</option><option v-for="course in store.courses" :key="course.id" :value="String(course.id)">{{ labelCourse(course, store.categories, store.spaceId, value => localized(value)) }}</option></select></div>
				<button type="button" class="btn btn-outline-secondary btn-sm" @click="filters = { search: '', status: '', course: '' }">Effacer</button>
			</div>
		</div>

		<div v-if="store.loading && !rows.length" class="py-3"><spinner /></div>
		<data-table v-else class="lms-table" :fields="fields" :items="rows" :pagination-enabled="true" :initial-per-page="20"
			:row-hover="true" :clickable-row="true" :auto-scroll-enabled="true" default-sort-key="statusLabel" table-class="align-middle"
			@click:row="edit">
			<template #cell_statusLabel="{ item }"><span class="badge" :class="item.trashed ? 'text-bg-danger' : item.published ? 'text-bg-success' : 'text-bg-secondary'">{{ item.trashed ? 'Corbeille' : item.published ? 'Publié' : 'Dépublié' }}</span></template>
			<template #cell_titleLabel="{ item }"><strong>{{ item.titleLabel }}</strong></template>
			<template #cell_courseLabel="{ item }">{{ item.courseLabel }}</template>
			<template #cell_actions="{ item }">
				<div class="d-flex justify-content-end gap-2">
					<button v-if="store.canEdit" type="button" class="btn btn-outline-primary btn-sm" :disabled="store.busy" @click.stop="edit(item)">Modifier</button>
					<button v-if="store.canEdit" type="button" class="btn btn-outline-danger btn-sm" :disabled="store.busy" @click.stop="remove(item)">{{ item.trashed ? 'Supprimer définitivement' : 'Supprimer' }}</button>
				</div>
			</template>
			<template #empty>Aucun topic.</template>
		</data-table>
		</template>

		<div v-else class="lms-editor-page">
			<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
				<div class="d-flex flex-wrap gap-2">
					<button type="submit" form="lms-topic-editor-form" class="btn btn-primary btn-sm ctrl-s" :disabled="!store.canEdit || store.busy">
						<span v-if="store.busy" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />Enregistrer
					</button>
					<button type="button" class="btn btn-outline-primary btn-sm" :disabled="store.busy" @click="save(true)">Enregistrer et fermer</button>
					<button type="button" class="btn btn-outline-secondary btn-sm" :disabled="store.busy" @click="closeEditor">Fermer</button>
				</div>
				<h3 class="h5 mb-0">{{ form.id ? 'Modifier le topic' : 'Nouveau topic' }}</h3>
			</div>
				<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>
				<form id="lms-topic-editor-form" @submit.prevent="save(false)">
					<div class="row g-3">
						<div class="col-12 col-lg-7"><lms_localized_field v-model="form.title" label="Titre" :locales="store.locales" :space-id="store.spaceId" required :max-length="200" /></div>
						<div class="col-12 col-lg-5"><label class="form-label" for="lms-topic-form-course">Cours</label><select id="lms-topic-form-course" v-model.number="form.courseId" class="form-select" required><option :value="null">Choisir un cours</option><option v-for="course in store.courses" :key="course.id" :value="course.id">{{ labelCourse(course, store.categories, store.spaceId, value => localized(value)) }}</option></select></div>
						<div class="col-12"><lms_localized_field v-model="form.description" label="Description" :locales="store.locales" mode="textarea" :space-id="store.spaceId" :max-length="50000" /></div>
						<div class="col-12 col-lg-4"><label class="form-label" for="lms-topic-role">Rôle requis</label><select id="lms-topic-role" v-model="form.accessRoleId" class="form-select"><option :value="null">Aucun rôle</option><option v-for="role in store.roles" :key="role.id" :value="role.id">{{ role.name }}</option></select><small class="form-text">Les visiteurs sans ce rôle ne voient pas le topic ni ses leçons.</small></div>
						<div class="col-6 col-lg-2"><label class="form-label" for="lms-topic-order">Ordre</label><input id="lms-topic-order" v-model.number="form.ordering" class="form-control" type="number" min="0" step="1"></div>
						<div class="col-6 col-lg-2 d-flex align-items-end"><div class="form-check form-switch mb-2"><input id="lms-topic-published" v-model="form.published" class="form-check-input" type="checkbox"><label class="form-check-label" for="lms-topic-published">Publié</label></div></div>
					</div>
				</form>
		</div>
	</section>
</template>

<script>
import LmsLocalizedField from './LmsLocalizedField.vue'
import { courseLabel as formatCourseLabel } from './lmsLabels.js'
import { loadFilters, saveFilters } from './lmsFilterStorage.js'
import { DataTable, Spinner, useUi } from '@tycms/api/v1'

export default {
	components: { lms_localized_field: LmsLocalizedField, 'data-table': DataTable, spinner: Spinner },
	setup() {
		return { ui: useUi() }
	},
	props: {
		editId: { type: Number, default: null },
		newMode: { type: Boolean, default: false },
	},
	data() {
		return {
			success: '', editorOpen: false,
			filters: loadFilters('topics', { search: '', status: '', course: '' }),
			form: { id: null, title: {}, description: {}, courseId: null, published: true, ordering: 0 },
			fields: [
				{ key: 'statusLabel', label: 'Statut', sortable: true },
				{ key: 'titleLabel', label: 'Titre', filter: 'search', sortable: true },
				{ key: 'courseLabel', label: 'Cours', filter: 'search', sortable: true },
				{ key: 'roleLabel', label: 'Rôle', sortable: true },
				{ key: 'ordering', label: 'Ordre', sortable: true },
				{ key: 'id', label: 'ID', sortable: true },
				{ key: 'actions', label: '', class: 'text-end' },
			],
		}
	},
	computed: {
		store() { return this.ui.stores.useAdminLmsStore() },
		rows() {
			const query = this.filters.search.toLocaleLowerCase()
			return this.store.topics.map(topic => ({
				...topic,
				trashed: topic.trashed === true,
				statusCode: topic.trashed ? 'trash' : (topic.published ? '1' : '0'),
				titleLabel: this.localized(topic.title),
				courseLabel: this.localized(topic.courseTitle),
				roleLabel: this.roleLabel(topic.accessRoleId),
				statusLabel: topic.trashed ? 'Corbeille' : (topic.published ? 'Publié' : 'Dépublié'),
			})).filter(topic => {
				if (query && !topic.titleLabel.toLocaleLowerCase().includes(query)) return false
				if (this.filters.status !== '' && String(topic.statusCode) !== this.filters.status) return false
				if (this.filters.course !== '' && String(topic.courseId) !== this.filters.course) return false
				return true
			})
		},
	},
	async mounted() {
		if (this.store.spaceId === null) await this.store.load()
		if (this.newMode) {
			this.form = { id: null, title: {}, description: {}, courseId: this.store.courses[0]?.id ?? null, accessRoleId: null, published: true, ordering: 0 }
			this.editorOpen = true
		} else if (this.editId !== null) {
			const topic = this.store.topics.find(candidate => candidate.id === this.editId)
			if (topic) this.setEditor(topic)
		}
	},
	watch: {
		filters: {
			deep: true,
			handler(value) { saveFilters('topics', value) },
		},
	},
	methods: {
		labelCourse(course, categories, spaceId, localize) {
			return formatCourseLabel(course, categories, spaceId, localize)
		},
		roleLabel(roleId) {
			if (roleId === null || roleId === undefined) return 'Tous'
			return this.store.roles.find(role => role.id === roleId)?.name ?? `Rôle #${roleId}`
		},
		localized(value) {
			if (typeof value === 'string') return value
			if (!value || typeof value !== 'object') return ''
			for (const locale of this.store.locales) if (value[locale]) return value[locale]
			return Object.values(value).find(text => typeof text === 'string' && text.trim() !== '') ?? ''
		},
		create() {
			this.$router.push('/lms/topics/new')
		},
		edit(item) {
			this.$router.push(`/lms/topics/${item.id}`)
		},
		setEditor(item) {
			this.form = { id: item.id, title: item.title, description: item.description ?? {}, courseId: item.courseId, accessRoleId: item.accessRoleId ?? null, published: item.published, ordering: item.ordering }
			this.editorOpen = true
		},
		closeEditor() { this.$router.push('/lms/topics') },
		async save(closeAfter = true) {
			if (!this.form.courseId) { this.store.error = 'Choisissez un cours.'; return }
			const saved = await this.store.saveTopic({ id: this.form.id, courseId: this.form.courseId, title: this.form.title, description: this.form.description, accessRoleId: this.form.accessRoleId, published: this.form.published, ordering: this.form.ordering })
			if (!saved) return
			if (closeAfter) {
				this.closeEditor()
				return
			}
			if (Number.isInteger(saved)) this.form.id = saved
		},
		async remove(item) {
			if (item.trashed) {
				if (!await this.ui.askYesNoAsync(`Supprimer définitivement le topic « ${item.titleLabel} » ?`)) return
				if (await this.store.purgeTopic(item.id)) this.success = 'Topic supprimé définitivement.'
				return
			}
				if (!await this.ui.askYesNoAsync(`Mettre le topic « ${item.titleLabel} » à la corbeille ?`)) return
			if (await this.store.deleteTopic(item.id)) this.success = 'Topic mis à la corbeille.'
		},
	},
}
</script>

<style scoped>
.lms-table :deep(table) { width: auto; max-width: 100%; }
</style>
