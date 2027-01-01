<template>
	<section>
		<template v-if="!editorOpen">
		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
			<div>
				<p class="text-body-secondary mb-0">Space <strong>{{ store.spaceTitle }}</strong>.</p>
			</div>
			<button v-if="store.canEdit" type="button" class="btn btn-primary btn-sm" :disabled="store.busy" @click="create">
				+ {{ section === 'categories' ? 'Nouvelle catégorie' : 'Nouveau cours' }}
			</button>
		</div>

		<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>
		<div v-if="success" class="alert alert-success" role="status">{{ success }}</div>
		<div v-if="!store.canEdit" class="alert alert-warning" role="alert">Vous pouvez consulter cette liste mais pas la modifier.</div>

		<div class="lms-filters card mb-3">
			<div class="card-body d-flex flex-wrap align-items-end gap-3 py-2">
				<div>
					<label class="form-label small mb-1" for="lms-filter-search">Recherche</label>
					<input id="lms-filter-search" v-model.trim="filters.search" class="form-control form-control-sm" type="search" placeholder="Titre ou slug">
				</div>
				<div>
					<label class="form-label small mb-1" for="lms-filter-status">Statut</label>
					<select id="lms-filter-status" v-model="filters.status" class="form-select form-select-sm">
						<option value="">Tous</option>
						<option value="1">Publié</option>
						<option value="0">Dépublié</option>
						<option value="trash">Corbeille</option>
					</select>
				</div>
				<div v-if="section === 'categories'">
					<label class="form-label small mb-1" for="lms-filter-parent">Catégorie parente</label>
					<select id="lms-filter-parent" v-model="filters.parent" class="form-select form-select-sm">
						<option value="">Toutes</option>
						<option value="root">Racines</option>
						<option v-for="category in rootCategories" :key="category.id" :value="String(category.id)">{{ labelCategory(category, store.categories, value => localized(value)) }}</option>
					</select>
				</div>
				<div v-if="section === 'courses'">
					<label class="form-label small mb-1" for="lms-filter-category">Catégorie</label>
					<select id="lms-filter-category" v-model="filters.category" class="form-select form-select-sm">
						<option value="">Toutes</option>
						<option v-for="category in store.categories" :key="category.id" :value="String(category.id)">{{ labelCategory(category, store.categories, value => localized(value)) }}</option>
					</select>
				</div>
				<div v-if="section === 'courses'">
					<label class="form-label small mb-1" for="lms-filter-type">Type</label>
					<select id="lms-filter-type" v-model="filters.type" class="form-select form-select-sm">
						<option value="">Tous</option>
						<option value="free">Gratuit</option>
						<option value="paid">Payant</option>
					</select>
				</div>
				<button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">Effacer</button>
			</div>
		</div>

		<div v-if="store.loading && !rows.length" class="py-3"><spinner /></div>
		<data-table v-else class="lms-table" :fields="fields" :items="rows" :pagination-enabled="true"
			:initial-per-page="20" :row-hover="true" :clickable-row="true" :auto-scroll-enabled="true" default-sort-key="statusLabel" table-class="align-middle"
			@click:row="edit">
			<template #cell_statusLabel="{ item }">
				<span class="badge" :class="item.trashed ? 'text-bg-danger' : item.published ? 'text-bg-success' : 'text-bg-secondary'">{{ item.trashed ? 'Corbeille' : item.published ? 'Publié' : 'Dépublié' }}</span>
			</template>
			<template #cell_titleLabel="{ item }"><strong>{{ item.titleLabel }}</strong></template>
			<template #cell_actions="{ item }">
				<div class="d-flex justify-content-end gap-2">
					<button v-if="store.canEdit" type="button" class="btn btn-outline-primary btn-sm" :disabled="store.busy" @click.stop="edit(item)">Modifier</button>
					<button v-if="store.canEdit" type="button" class="btn btn-outline-danger btn-sm" :disabled="store.busy" @click.stop="remove(item)">{{ item.trashed ? 'Supprimer définitivement' : 'Supprimer' }}</button>
				</div>
			</template>
			<template #empty>Aucun élément.</template>
		</data-table>
		</template>

		<div v-else class="lms-editor-page">
			<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
				<div class="d-flex flex-wrap gap-2">
					<button type="submit" form="lms-editor-form" class="btn btn-primary btn-sm ctrl-s" :disabled="!store.canEdit || store.busy">
						<span v-if="store.busy" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />Enregistrer
					</button>
					<button type="button" class="btn btn-outline-primary btn-sm" :disabled="store.busy" @click="save(true)">Enregistrer et fermer</button>
					<button type="button" class="btn btn-outline-secondary btn-sm" :disabled="store.busy" @click="closeEditor">Fermer</button>
				</div>
				<h3 class="h5 mb-0">{{ section === 'categories' ? (form.id ? 'Modifier la catégorie' : 'Nouvelle catégorie') : (form.id ? 'Modifier le cours' : 'Nouveau cours') }}</h3>
			</div>
				<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>
				<form v-if="section === 'categories'" id="lms-editor-form" @submit.prevent="save(false)">
					<div class="row g-3">
						<div class="col-12 col-lg-7">
							<lms_localized_field v-model="form.title" label="Titre" :locales="store.locales" :space-id="store.spaceId" required :max-length="200" />
						</div>
						<div class="col-12 col-lg-5">
							<label class="form-label" for="lms-category-parent">Catégorie parente</label>
							<select id="lms-category-parent" v-model.number="form.parentId" class="form-select" :disabled="categoryHasChildren">
								<option :value="null">Aucune — catégorie racine</option>
								<option v-for="parent in categoryParentOptions" :key="parent.id" :value="parent.id">{{ labelCategory(parent, store.categories, value => localized(value)) }}</option>
							</select>
							<small v-if="categoryHasChildren" class="form-text">Cette catégorie contient déjà des sous-catégories.</small>
						</div>
						<div class="col-12">
							<lms_localized_field v-model="form.description" label="Description" :locales="store.locales" mode="textarea" :space-id="store.spaceId" :max-length="50000" />
						</div>
						<div class="col-12">
							<lms_localized_field v-model="form.acceptanceMessage" label="Message d’acceptation des prérequis" :locales="store.locales" mode="rich" :space-id="store.spaceId" :max-length="50000" />
							<small class="form-text">Utilisez <code>%user_name%</code> et <code>%acceptance_lessons%</code>. Vide : hérite de la catégorie parente puis du réglage LMS du Space.</small>
						</div>
						<div class="col-12">
							<lms_localized_field v-model="form.acceptanceLessonTemplate" label="Texte de chaque leçon à accepter" :locales="store.locales" mode="rich" :space-id="store.spaceId" :max-length="20000" />
							<small class="form-text">Ligne répétée pour chaque prérequis : <code>%title%</code>, <code>%url%</code>, <code>%course_title%</code>.</small>
						</div>
						<div class="col-6 col-lg-2">
							<label class="form-label" for="lms-category-order">Ordre</label>
							<input id="lms-category-order" v-model.number="form.ordering" class="form-control" type="number" min="0" step="1">
						</div>
						<div class="col-6 col-lg-2 d-flex align-items-end">
							<div class="form-check form-switch mb-2">
								<input id="lms-category-published" v-model="form.published" class="form-check-input" type="checkbox">
								<label class="form-check-label" for="lms-category-published">Publiée</label>
							</div>
						</div>
						<template v-if="form.parentId === null">
							<div class="col-12"><hr class="my-1"></div>
							<div class="col-12 col-lg-5">
								<label class="form-label" for="lms-category-menu">Fil d’Ariane — menu programme</label>
								<select id="lms-category-menu" v-model.number="form.breadcrumbMenuId" class="form-select">
									<option :value="null">Aucun fil d’Ariane</option>
									<option v-for="item in store.menuItems" :key="item.id" :value="item.id">{{ item.label }}</option>
								</select>
							</div>
							<div class="col-12 col-lg-7 d-flex flex-wrap align-items-end gap-3">
								<div class="form-check form-switch mb-2"><input id="lms-bc-course" v-model="form.showCourse" class="form-check-input" type="checkbox"><label class="form-check-label" for="lms-bc-course">Afficher le cours</label></div>
								<div class="form-check form-switch mb-2"><input id="lms-bc-topic" v-model="form.showTopic" class="form-check-input" type="checkbox"><label class="form-check-label" for="lms-bc-topic">Afficher le topic</label></div>
								<div class="form-check form-switch mb-2"><input id="lms-bc-lesson" v-model="form.showLesson" class="form-check-input" type="checkbox"><label class="form-check-label" for="lms-bc-lesson">Afficher la leçon</label></div>
							</div>
						</template>
					</div>
				</form>

				<form v-else id="lms-editor-form" @submit.prevent="save(false)">
					<div class="row g-3">
						<div class="col-12 col-lg-7"><lms_localized_field v-model="form.title" label="Titre" :locales="store.locales" :space-id="store.spaceId" required :max-length="200" /></div>
						<div class="col-12 col-lg-5"><label class="form-label" for="lms-course-slug">Identifiant d’URL</label><input id="lms-course-slug" v-model.trim="form.slug" class="form-control" type="text" maxlength="191" placeholder="Laisser vide pour générer"></div>
						<div class="col-12"><lms_localized_field v-model="form.shortDescription" label="Description courte" :locales="store.locales" mode="textarea" :space-id="store.spaceId" :max-length="500" /></div>
						<div class="col-12"><lms_localized_field v-model="form.description" label="Description complète" :locales="store.locales" mode="rich" :space-id="store.spaceId" /></div>
						<div class="col-12 col-lg-6"><label class="form-label" for="lms-course-image">Image</label><input id="lms-course-image" v-model.trim="form.image" class="form-control" type="text" maxlength="500" placeholder="/medias/..."></div>
						<div class="col-12 col-lg-6"><label class="form-label" for="lms-course-video">Vidéo de présentation</label><input id="lms-course-video" v-model.trim="form.videoUrl" class="form-control" type="text" maxlength="500"></div>
						<div class="col-6 col-lg-2"><label class="form-label" for="lms-course-price">Prix</label><input id="lms-course-price" v-model.number="form.price" class="form-control" type="number" min="0" step="0.01"></div>
						<div class="col-6 col-lg-2"><label class="form-label" for="lms-course-sale">Prix promotionnel</label><input id="lms-course-sale" v-model="form.salePrice" class="form-control" type="number" min="0" step="0.01" placeholder="Aucun"></div>
						<div class="col-6 col-lg-2"><label class="form-label" for="lms-course-currency">Devise</label><select id="lms-course-currency" v-model="form.currency" class="form-select"><option v-for="currency in currencies" :key="currency" :value="currency">{{ currency }}</option></select></div>
						<div class="col-6 col-lg-2"><label class="form-label" for="lms-course-order">Ordre</label><input id="lms-course-order" v-model.number="form.ordering" class="form-control" type="number" min="0" step="1"></div>
						<div class="col-12 col-lg-4 d-flex align-items-end gap-3">
							<div class="form-check form-switch mb-2"><input id="lms-course-featured" v-model="form.featured" class="form-check-input" type="checkbox"><label class="form-check-label" for="lms-course-featured">En vedette</label></div>
							<div class="form-check form-switch mb-2"><input id="lms-course-published" v-model="form.published" class="form-check-input" type="checkbox"><label class="form-check-label" for="lms-course-published">Publié</label></div>
						</div>
						<div class="col-12">
							<label class="form-label" for="lms-course-required">Leçons d’acceptation requises pour ce cours</label>
							<lms_multi_picker v-model="form.requiredLessonIds" :options="requiredLessonOptions" add-label="Ajouter une leçon requise" />
							<small class="form-text">Ces leçons sont ajoutées aux prérequis de chaque leçon du cours. Elles peuvent appartenir à un autre cours.</small>
						</div>
					</div>

					<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 mb-2">
						<h4 class="h6 mb-0">Publications</h4>
						<button type="button" class="btn btn-outline-primary btn-sm" :disabled="!canAddPublication || !store.canEdit" @click="addPublication">Ajouter une publication</button>
					</div>
					<div class="table-responsive">
						<table class="table table-sm align-middle">
							<thead><tr><th>Space</th><th>Catégorie</th><th>Rôle gratuit</th><th>Ordre</th><th></th></tr></thead>
							<tbody>
								<tr v-for="(publication, index) in form.publications" :key="index">
									<td><select v-model.number="publication.spaceId" class="form-select form-select-sm" :disabled="publication.spaceId === store.spaceId" @change="changePublicationSpace(publication)"><option v-for="space in store.publicationSpaces" :key="space.id" :value="space.id">{{ space.title }}</option></select></td>
									<td><select v-model.number="publication.categoryId" class="form-select form-select-sm"><option v-for="category in categoriesForSpace(publication.spaceId)" :key="category.id" :value="category.id">{{ labelCategory(category, categoriesForSpace(publication.spaceId), value => localized(value)) }}</option></select></td>
									<td><select v-model="publication.accessRoleId" class="form-select form-select-sm" :disabled="Number(form.price) > 0"><option :value="null">Aucun rôle</option><option v-for="role in rolesForSpace(publication.spaceId)" :key="role.id" :value="role.id">{{ role.name }}</option></select></td>
									<td><input v-model.number="publication.ordering" class="form-control form-control-sm" type="number" min="0" step="1"></td>
									<td class="text-end"><button v-if="publication.spaceId !== store.spaceId" type="button" class="btn btn-outline-danger btn-sm" :disabled="!store.canEdit" @click="removePublication(index)">Retirer</button><span v-else class="badge text-bg-light">Space propriétaire</span></td>
								</tr>
								<tr v-if="!form.publications.length"><td colspan="5" class="text-muted">Ajoutez au moins la publication du Space propriétaire.</td></tr>
							</tbody>
						</table>
					</div>
				</form>
		</div>
	</section>
</template>

<script>
import LmsLocalizedField from './LmsLocalizedField.vue'
import LmsMultiPicker from './LmsMultiPicker.vue'
import { categoryLabel as formatCategoryLabel, lessonLabel } from './lmsLabels.js'
import { loadFilters, saveFilters } from './lmsFilterStorage.js'
import { DataTable, Spinner, useUi } from '@tycms/api/v1'

export default {
	components: { lms_localized_field: LmsLocalizedField, lms_multi_picker: LmsMultiPicker, 'data-table': DataTable, spinner: Spinner },
	setup() {
		return { ui: useUi() }
	},
	props: {
		section: { type: String, default: 'categories' },
		editId: { type: Number, default: null },
		newMode: { type: Boolean, default: false },
	},
	data() {
		return {
			success: '',
			editorOpen: false,
			currencies: ['EUR', 'USD', 'CHF', 'GBP', 'CAD'],
			filters: loadFilters('catalogue.' + this.section, { search: '', status: '', parent: '', category: '', type: '' }),
			form: this.newCategoryForm(),
			categoryFields: [
				{ key: 'statusLabel', label: 'Statut', filter: 'select', sortable: true },
				{ key: 'titleLabel', label: 'Titre', filter: 'search', sortable: true },
				{ key: 'parentLabel', label: 'Catégorie parente', filter: 'search', sortable: true },
				{ key: 'ordering', label: 'Ordre', sortable: true },
				{ key: 'id', label: 'ID', sortable: true },
				{ key: 'actions', label: '', class: 'text-end' },
			],
			courseFields: [
				{ key: 'statusLabel', label: 'Statut', filter: 'select', sortable: true },
				{ key: 'titleLabel', label: 'Titre', filter: 'search', sortable: true },
				{ key: 'categoryLabel', label: 'Catégorie', filter: 'search', sortable: true },
				{ key: 'typeLabel', label: 'Type', filter: 'select', sortable: true },
				{ key: 'roleLabel', label: 'Rôle' },
				{ key: 'publicationLabel', label: 'Publications' },
				{ key: 'id', label: 'ID', sortable: true },
				{ key: 'actions', label: '', class: 'text-end' },
			],
		}
	},
	computed: {
		store() { return this.ui.stores.useAdminLmsStore() },
		fields() { return this.section === 'categories' ? this.categoryFields : this.courseFields },
		requiredLessonCandidates() { return this.store.lessons.filter(lesson => lesson.published !== false) },
		requiredLessonOptions() {
			return this.requiredLessonCandidates.map(lesson => ({
				value: lesson.id,
				label: lessonLabel(lesson, this.store.topics, this.store.courses, this.store.categories, this.store.spaceId, value => this.localized(value)),
			}))
		},
		rootCategories() { return this.store.categories.filter(category => category.parentId === null) },
		categoryRows() {
			return this.store.categories.map(category => ({
					...category,
					trashed: category.trashed === true,
					statusCode: category.trashed ? 'trash' : (category.published ? '1' : '0'),
				titleLabel: this.localized(category.title),
				parentLabel: category.parentId === null ? '—' : this.localized(this.store.categories.find(parent => parent.id === category.parentId)?.title),
				statusLabel: category.trashed ? 'Corbeille' : (category.published ? 'Publié' : 'Dépublié'),
			}))
		},
		courseRows() {
			return this.store.courses.map(course => {
				const owner = course.publications.find(publication => publication.spaceId === this.store.spaceId)
					?? course.publications[0]
				return {
					...course,
					trashed: course.trashed === true,
					statusCode: course.trashed ? 'trash' : (course.published ? '1' : '0'),
					titleLabel: this.localized(course.title),
					categoryLabel: owner
						? (() => {
							const category = this.store.categories.find(candidate => candidate.id === owner.categoryId)
							return category
								? formatCategoryLabel(category, this.store.categories, value => this.localized(value))
								: this.localized(owner.categoryTitle)
						})()
						: '—',
					typeLabel: Number(course.price) > 0 ? 'Payant' : 'Gratuit',
					// Le rôle affiché est celui de la publication du Space courant.
					roleLabel: this.roleLabel(owner?.accessRoleId),
					publicationLabel: course.publications.length ? `${course.publications.length} Space(s)` : '—',
					ownerCategoryId: owner?.categoryId ?? null,
					statusLabel: course.trashed ? 'Corbeille' : (course.published ? 'Publié' : 'Dépublié'),
				}
			})
		},
		rows() {
			const source = this.section === 'categories' ? this.categoryRows : this.courseRows
			const query = this.filters.search.toLocaleLowerCase()
			return source.filter(item => {
				if (query && !`${item.titleLabel} ${item.slug ?? ''}`.toLocaleLowerCase().includes(query)) return false
				if (this.filters.status !== '' && String(item.statusCode) !== this.filters.status) return false
				if (this.section === 'categories') {
					if (this.filters.parent === 'root' && item.parentId !== null) return false
					else if (this.filters.parent !== '' && this.filters.parent !== 'root' && String(item.parentId) !== this.filters.parent) return false
				} else {
					if (this.filters.category !== '' && String(item.ownerCategoryId ?? '') !== this.filters.category) return false
					if (this.filters.type !== '' && (this.filters.type === 'paid') !== (Number(item.price) > 0)) return false
				}
				return true
			})
		},
		categoryParentOptions() { return this.store.categories.filter(category => category.parentId === null && category.id !== this.form.id) },
		categoryHasChildren() { return this.form.id !== null && this.store.categories.some(category => category.parentId === this.form.id) },
		usedPublicationSpaces() { return new Set((this.form.publications ?? []).map(row => row.spaceId)) },
		canAddPublication() { return this.store.publicationSpaces.some(space => !this.usedPublicationSpaces.has(space.id)) },
	},
	async mounted() {
		if (this.store.spaceId === null) await this.store.load()
		if (this.newMode) {
			this.initNew()
		} else if (this.editId !== null) {
			const item = this.section === 'categories'
				? this.store.categories.find(category => category.id === this.editId)
				: this.store.courses.find(course => course.id === this.editId)
			if (item) this.setEditor(item)
		}
	},
	watch: {
		filters: {
			deep: true,
			handler(value) { saveFilters('catalogue.' + this.section, value) },
		},
		section() {
			this.filters = loadFilters('catalogue.' + this.section, { search: '', status: '', parent: '', category: '', type: '' })
		},
	},
	methods: {
		labelCategory(category, categories, localize) {
			return formatCategoryLabel(category, categories, localize)
		},
		newCategoryForm() {
			return { id: null, title: {}, description: {}, acceptanceMessage: {}, acceptanceLessonTemplate: {}, parentId: null, published: true, ordering: 0, breadcrumbMenuId: null, showCourse: true, showTopic: false, showLesson: true, publications: [] }
		},
		newCourseForm() {
			return { id: null, title: {}, slug: '', shortDescription: {}, description: {}, image: '', videoUrl: '', price: 0, salePrice: '', currency: 'EUR', featured: false, published: true, ordering: 0, requiredLessonIds: [], publications: [] }
		},
		localized(value) {
			if (typeof value === 'string') return value
			if (!value || typeof value !== 'object') return ''
			const locales = this.store.locales.length ? this.store.locales : Object.keys(value)
			for (const locale of locales) if (value[locale]) return value[locale]
			return Object.values(value).find(text => typeof text === 'string' && text.trim() !== '') ?? ''
		},
		categoriesForSpace(spaceId) { return this.store.publicationSpaces.find(space => space.id === spaceId)?.categories ?? [] },
		rolesForSpace(spaceId) { return this.store.publicationSpaces.find(space => space.id === spaceId)?.roles ?? [] },
		roleLabel(roleId) {
			if (roleId === null || roleId === undefined) return 'Tous'
			return this.store.roles.find(role => role.id === roleId)?.name ?? `Rôle #${roleId}`
		},
		clearFilters() { this.filters = { search: '', status: '', parent: '', category: '', type: '' } },
		initNew() {
			this.form = this.newCategoryForm()
			if (this.section === 'courses') {
				this.form = this.newCourseForm()
				const current = this.store.publicationSpaces.find(space => space.id === this.store.spaceId)
				const categoryId = current?.categories?.[0]?.id
				if (categoryId !== undefined) this.form.publications.push({ spaceId: this.store.spaceId, categoryId, accessRoleId: null, ordering: 0 })
			}
			this.editorOpen = true
		},
		setEditor(item) {
			this.form = this.section === 'categories'
				? { id: item.id, title: item.title, description: item.description ?? {}, acceptanceMessage: item.acceptanceMessage ?? {}, acceptanceLessonTemplate: item.acceptanceLessonTemplate ?? {}, parentId: item.parentId, published: item.published, ordering: item.ordering, breadcrumbMenuId: item.breadcrumbMenuId, showCourse: item.showCourse, showTopic: item.showTopic, showLesson: item.showLesson, publications: [] }
				: { id: item.id, title: item.title, slug: item.slug, shortDescription: item.shortDescription ?? {}, description: item.description ?? {}, image: item.image ?? '', videoUrl: item.videoUrl ?? '', price: Number(item.price), salePrice: item.salePrice ?? '', currency: item.currency || 'EUR', featured: item.featured, published: item.published, ordering: item.ordering, requiredLessonIds: item.requiredLessonIds ?? [], publications: item.publications.map(publication => ({ spaceId: publication.spaceId, categoryId: publication.categoryId, accessRoleId: publication.accessRoleId, ordering: publication.ordering })) }
			this.editorOpen = true
		},
		closeEditor() {
			this.$router.push(this.section === 'categories' ? '/lms/categories' : '/lms/courses')
		},
		create() {
			this.$router.push(this.section === 'categories' ? '/lms/categories/new' : '/lms/courses/new')
		},
		edit(item) {
			this.$router.push(
				this.section === 'categories' ? `/lms/categories/${item.id}` : `/lms/courses/${item.id}`,
			)
		},
		async save(closeAfter = true) {
			this.success = ''
			const saved = this.section === 'categories'
				? await this.store.saveCategory({ id: this.form.id, title: this.form.title, description: this.form.description, acceptanceMessage: this.form.acceptanceMessage, acceptanceLessonTemplate: this.form.acceptanceLessonTemplate, parentId: this.form.parentId, published: this.form.published, ordering: this.form.ordering, breadcrumbMenuId: this.form.breadcrumbMenuId, showCourse: this.form.showCourse, showTopic: this.form.showTopic, showLesson: this.form.showLesson })
				: await this.store.saveCourse({ id: this.form.id, title: this.form.title, slug: this.form.slug, shortDescription: this.form.shortDescription, description: this.form.description, image: this.form.image, videoUrl: this.form.videoUrl, price: this.form.price === '' ? 0 : this.form.price, salePrice: this.form.salePrice === '' ? null : this.form.salePrice, currency: this.form.currency, featured: this.form.featured, published: this.form.published, ordering: this.form.ordering, requiredLessonIds: this.form.requiredLessonIds, publications: this.form.publications })
			if (!saved) return
			if (closeAfter) {
				this.closeEditor()
				return
			}
			if (Number.isInteger(saved)) this.form.id = saved
		},
		async remove(item) {
			if (item.trashed) {
				if (!await this.ui.askYesNoAsync(`Supprimer définitivement « ${item.titleLabel} » ?`)) return
				const done = this.section === 'categories' ? await this.store.purgeCategory(item.id) : await this.store.purgeCourse(item.id)
				if (done) this.success = 'Élément supprimé définitivement.'
				return
			}
				if (!await this.ui.askYesNoAsync(`Mettre « ${item.titleLabel} » à la corbeille ?`)) return
			const done = this.section === 'categories' ? await this.store.deleteCategory(item.id) : await this.store.deleteCourse(item.id)
			if (done) this.success = 'Élément mis à la corbeille.'
		},
		addPublication() {
			const space = this.store.publicationSpaces.find(candidate => !this.usedPublicationSpaces.has(candidate.id))
			if (!space) return
			const categoryId = space.categories?.[0]?.id ?? null
			if (categoryId === null) { this.store.error = 'Créez d’abord une catégorie dans cet espace.'; return }
			this.form.publications.push({ spaceId: space.id, categoryId, accessRoleId: null, ordering: 0 })
		},
		changePublicationSpace(publication) {
			publication.categoryId = this.categoriesForSpace(publication.spaceId)?.[0]?.id ?? null
			publication.accessRoleId = null
		},
		removePublication(index) { this.form.publications.splice(index, 1) },
	},
}
</script>

<style scoped>
.lms-table { width: 100%; }
.lms-table :deep(table) { width: auto; }
</style>
