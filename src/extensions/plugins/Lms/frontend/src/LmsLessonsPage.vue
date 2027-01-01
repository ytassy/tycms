<template>
	<section>
		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
			<div>
				<p class="text-body-secondary mb-0">Le contenu des leçons est en texte riche.</p>
			</div>
			<button v-if="store.canEdit" type="button" class="btn btn-primary btn-sm" :disabled="store.busy" @click="create">+ Nouvelle leçon</button>
		</div>

		<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>
		<div v-if="success" class="alert alert-success" role="status">{{ success }}</div>

		<div class="lms-filters card mb-3">
			<div class="card-body d-flex flex-wrap align-items-end gap-3 py-2">
				<div><label class="form-label small mb-1" for="lms-lesson-search">Recherche</label><input id="lms-lesson-search" v-model.trim="filters.search" class="form-control form-control-sm" type="search" placeholder="Titre"></div>
				<div><label class="form-label small mb-1" for="lms-lesson-status">Statut</label><select id="lms-lesson-status" v-model="filters.status" class="form-select form-select-sm"><option value="">Tous</option><option value="1">Publiée</option><option value="0">Dépubliée</option><option value="trash">Corbeille</option></select></div>
				<div><label class="form-label small mb-1" for="lms-lesson-course-filter">Cours</label><select id="lms-lesson-course-filter" v-model="filters.course" class="form-select form-select-sm"><option value="">Tous</option><option v-for="course in store.courses" :key="course.id" :value="String(course.id)">{{ labelCourse(course, store.categories, store.spaceId, value => localized(value)) }}</option></select></div>
				<div><label class="form-label small mb-1" for="lms-lesson-topic-filter">Topic</label><select id="lms-lesson-topic-filter" v-model="filters.topic" class="form-select form-select-sm"><option value="">Tous</option><option v-for="topic in filteredTopics" :key="topic.id" :value="String(topic.id)">{{ labelTopicFilter(topic) }}</option></select></div>
				<div><label class="form-label small mb-1" for="lms-lesson-type-filter">Type</label><select id="lms-lesson-type-filter" v-model="filters.type" class="form-select form-select-sm"><option value="">Tous</option><option value="free">Gratuite</option><option value="paid">Payante</option></select></div>
				<button type="button" class="btn btn-outline-secondary btn-sm" @click="filters = { search: '', status: '', course: '', topic: '', type: '' }">Effacer</button>
			</div>
		</div>

		<div v-if="store.loading && !rows.length" class="py-3"><spinner /></div>
		<data-table v-else class="lms-table" :fields="fields" :items="rows" :pagination-enabled="true" :initial-per-page="20"
			:row-hover="true" :clickable-row="true" :auto-scroll-enabled="true" default-sort-key="statusLabel" table-class="align-middle"
			@click:row="edit">
			<template #cell_statusLabel="{ item }"><span class="badge" :class="item.trashed ? 'text-bg-danger' : item.published ? 'text-bg-success' : 'text-bg-secondary'">{{ item.trashed ? 'Corbeille' : item.published ? 'Publiée' : 'Dépubliée' }}</span></template>
			<template #cell_titleLabel="{ item }">{{ item.titleLabel }}</template>
			<template #cell_courseLabel="{ item }">{{ item.courseLabel }}</template>
			<template #cell_topicLabel="{ item }">{{ item.topicLabel || '—' }}</template>
			<template #cell_contentLabel="{ item }">{{ item.hasContent ? 'Oui' : 'Non' }}</template>
			<template #cell_actions="{ item }">
				<div class="d-flex justify-content-end gap-2">
					<button v-if="store.canEdit" type="button" class="btn btn-outline-primary btn-sm" :disabled="store.busy" @click.stop="edit(item)">Modifier</button>
					<button v-if="store.canEdit" type="button" class="btn btn-outline-danger btn-sm" :disabled="store.busy" @click.stop="remove(item)">{{ item.trashed ? 'Supprimer définitivement' : 'Supprimer' }}</button>
				</div>
			</template>
			<template #empty>Aucune leçon.</template>
		</data-table>
	</section>
</template>

<script>
import { courseLabel as formatCourseLabel, statusIcon, topicLabel as formatTopicLabel } from './lmsLabels.js'
import { loadFilters, saveFilters } from './lmsFilterStorage.js'
import { DataTable, Spinner, useUi } from '@tycms/api/v1'

export default {
	components: { 'data-table': DataTable, spinner: Spinner },
	setup() {
		return { ui: useUi() }
	},
	data() {
		return {
			success: '',
			filters: loadFilters('lessons', { search: '', status: '', course: '', topic: '', type: '' }),
			fields: [
				{ key: 'statusLabel', label: 'Statut', sortable: true },
				{ key: 'titleLabel', label: 'Titre', filter: 'search', sortable: true },
				{ key: 'courseLabel', label: 'Cours', filter: 'search', sortable: true },
				{ key: 'topicLabel', label: 'Topic', filter: 'search', sortable: true },
				{ key: 'typeLabel', label: 'Type', sortable: true },
				{ key: 'contentLabel', label: 'Contenu', sortable: true },
				{ key: 'id', label: 'ID', sortable: true },
				{ key: 'actions', label: '', class: 'text-end' },
			],
		}
	},
	computed: {
		store() { return this.ui.stores.useAdminLmsStore() },
		filteredTopics() {
			if (this.filters.course === '') return this.store.topics
			return this.store.topics.filter(topic => String(topic.courseId) === this.filters.course)
		},
		rows() {
			const query = this.filters.search.toLocaleLowerCase()
			return this.store.lessons.map(lesson => ({
				...lesson,
				trashed: lesson.trashed === true,
				statusCode: lesson.trashed ? 'trash' : (lesson.published ? '1' : '0'),
				titleLabel: this.localized(lesson.title),
				courseLabel: this.localized(lesson.courseTitle),
				topicLabel: this.localized(lesson.topicTitle),
				typeLabel: lesson.lessonType === 'paid' ? 'Payante' : 'Gratuite',
				contentLabel: lesson.hasContent ? 'Oui' : 'Non',
				statusLabel: lesson.trashed ? 'Corbeille' : (lesson.published ? 'Publiée' : 'Dépubliée'),
			})).filter(lesson => {
				if (query && !lesson.titleLabel.toLocaleLowerCase().includes(query)) return false
				if (this.filters.status !== '' && String(lesson.statusCode) !== this.filters.status) return false
				if (this.filters.course !== '' && String(lesson.courseId) !== this.filters.course) return false
				if (this.filters.topic !== '' && String(lesson.topicId) !== this.filters.topic) return false
				if (this.filters.type !== '' && lesson.lessonType !== this.filters.type) return false
				return true
			})
		},
	},
	async mounted() {
		if (this.store.spaceId === null) await this.store.load()
	},
	watch: {
		filters: {
			deep: true,
			handler(value) { saveFilters('lessons', value) },
		},
		'filters.course'(course) {
			if (course === '') return
			if (this.filters.topic !== '' && !this.store.topics.some(topic => String(topic.id) === this.filters.topic && String(topic.courseId) === course)) {
				this.filters.topic = ''
			}
		},
	},
	methods: {
		labelCourse(course, categories, spaceId, localize) {
			return formatCourseLabel(course, categories, spaceId, localize)
		},
		labelTopic(topic, courses, categories, spaceId, localize) {
			return formatTopicLabel(topic, courses, categories, spaceId, localize)
		},
		labelTopicFilter(topic) {
			if (this.filters.course === '') {
				return formatTopicLabel(topic, this.store.courses, this.store.categories, this.store.spaceId, value => this.localized(value))
			}
			return `${statusIcon(topic.published)} ${this.localized(topic.title)}`
		},
		localized(value) {
			if (typeof value === 'string') return value
			if (!value || typeof value !== 'object') return ''
			for (const locale of this.store.locales) if (value[locale]) return value[locale]
			return Object.values(value).find(text => typeof text === 'string' && text.trim() !== '') ?? ''
		},
		create() {
			this.success = ''
			this.$router.push('/lms/lessons/new')
		},
		edit(item) {
			this.success = ''
			this.$router.push(`/lms/lessons/${item.id}`)
		},
		async remove(item) {
			if (item.trashed) {
				if (!await this.ui.askYesNoAsync(`Supprimer définitivement la leçon « ${item.titleLabel} » ?`)) return
				if (await this.store.purgeLesson(item.id)) this.success = 'Leçon supprimée définitivement.'
				return
			}
				if (!await this.ui.askYesNoAsync(`Mettre la leçon « ${item.titleLabel} » à la corbeille ?`)) return
			if (await this.store.deleteLesson(item.id)) this.success = 'Leçon mise à la corbeille.'
		},
	},
}
</script>

<style scoped>
.lms-table :deep(table) { width: auto; max-width: 100%; }
</style>
