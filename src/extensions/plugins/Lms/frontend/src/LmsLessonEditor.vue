<template>
	<section class="lms-lesson-editor">
		<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
			<div class="d-flex flex-wrap gap-2">
				<button type="button" class="btn btn-primary btn-sm ctrl-s" :disabled="saving || converting || !store.canEdit" @click="save(false)">
					<span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />Enregistrer
				</button>
				<button type="button" class="btn btn-outline-primary btn-sm" :disabled="saving || converting || !store.canEdit" @click="save(true)">Enregistrer et fermer</button>
				<button type="button" class="btn btn-outline-secondary btn-sm" :disabled="saving" @click="$emit('close')">Fermer</button>
			</div>
			<div>
				<p class="text-body-secondary mb-0">{{ courseHeading }}<template v-if="topicHeading"> — {{ topicHeading }}</template></p>
			</div>
		</div>

		<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>
		<div v-if="loading" class="py-3"><spinner /></div>

		<form v-else @submit.prevent="save(false)">
			<div class="row g-3">
				<div class="col-12 col-xl-8">
					<section class="card mb-3">
						<div class="card-body">
							<h3 class="h6 mb-3">Cours / Topic</h3>
							<div class="row g-3">
								<div class="col-12 col-md-6">
									<label class="form-label" for="lms-lesson-course">Cours</label>
									<select id="lms-lesson-course" v-model.number="form.courseId" class="form-select" required @change="changeCourse">
										<option :value="null">Choisir un cours</option>
										<option v-for="course in courseOptions" :key="course.value" :value="course.value">{{ course.label }}</option>
									</select>
								</div>
								<div class="col-12 col-md-6">
									<label class="form-label" for="lms-lesson-topic">Topic</label>
									<select id="lms-lesson-topic" v-model.number="form.topicId" class="form-select" required>
										<option :value="null">Choisir un topic</option>
										<option v-for="topic in topicOptions" :key="topic.value" :value="topic.value">{{ topic.label }}</option>
									</select>
								</div>
								<div class="col-12">
									<lms_localized_field v-model="form.title" label="Titre" :locales="store.locales" :space-id="store.spaceId" required :max-length="200" />
								</div>
								<div class="col-12">
									<span class="form-label d-block">Type de leçon</span>
									<div class="btn-group btn-group-sm" role="group" aria-label="Type de leçon">
										<input id="lms-lesson-free" v-model="form.lessonType" class="btn-check" type="radio" value="free">
										<label class="btn btn-outline-secondary" for="lms-lesson-free">Gratuite</label>
										<input id="lms-lesson-paid" v-model="form.lessonType" class="btn-check" type="radio" value="paid">
										<label class="btn btn-outline-secondary" for="lms-lesson-paid">Payante</label>
									</div>
								</div>
								<div class="col-12 col-md-7">
									<label class="form-label" for="lms-lesson-video">URL vidéo / audio</label>
									<input id="lms-lesson-video" v-model.trim="form.videoUrl" class="form-control" type="text" maxlength="500">
								</div>
								<div class="col-12 col-md-5">
									<label class="form-label" for="lms-lesson-slug">Identifiant d’URL</label>
									<input id="lms-lesson-slug" v-model.trim="form.slug" class="form-control" type="text" maxlength="191" placeholder="Laisser vide pour générer">
								</div>
							</div>
						</div>
					</section>

					</div>

				<div class="col-12 col-xl-4">
					<section class="card mb-3">
						<div class="card-body">
							<h3 class="h6 mb-3">Options</h3>
							<div class="form-check form-switch mb-2">
								<input id="lms-lesson-all" v-model="form.inAllLessons" class="form-check-input" type="checkbox">
								<label class="form-check-label" for="lms-lesson-all">Dans [ALL_LESSONS]</label>
							</div>
							<div class="mb-3">
								<label class="form-label" for="lms-lesson-role">Rôle requis</label>
								<select id="lms-lesson-role" v-model="form.accessRoleId" class="form-select">
									<option :value="null">Aucun rôle</option>
									<option v-for="role in store.roles" :key="role.id" :value="role.id">{{ role.name }}</option>
								</select>
								<small class="form-text">Les visiteurs sans ce rôle ne voient pas la leçon dans le cours.</small>
							</div>
							<div class="mb-3">
								<label class="form-label" for="lms-lesson-required">Leçons d’acceptation requises</label>
								<lms_multi_picker v-model="form.requiredLessonIds" :options="requiredOptions" add-label="Ajouter une leçon requise" empty-text="Aucune leçon disponible." />
								<small class="form-text">Sélectionnez les leçons dont l’acceptation est requise avant celle-ci.</small>
							</div>
							<div class="row g-3">
								<div class="col-6">
									<label class="form-label" for="lms-lesson-order">Ordre</label>
									<input id="lms-lesson-order" v-model.number="form.ordering" class="form-control" type="number" min="0" step="1">
								</div>
								<div class="col-6 d-flex align-items-end">
									<div class="form-check form-switch mb-2">
										<input id="lms-lesson-published" v-model="form.published" class="form-check-input" type="checkbox">
										<label class="form-check-label" for="lms-lesson-published">Publiée</label>
									</div>
								</div>
							</div>
							<p class="form-text mb-0">Le contenu est localisé. Le format actif (Markdown ou riche) se choisit dans la section Contenu.</p>
						</div>
					</section>
				</div>
				</div>

				<div class="mt-3">
					<section class="card mb-3">
						<div class="card-body">
							<h3 class="h6 mb-1">Contenu de la leçon</h3>
							<p class="form-text">Choisissez l’éditeur riche ou Markdown. Le Markdown est converti en HTML par le serveur.</p>
							<div class="mb-3">
								<span class="form-label d-block">Format du contenu</span>
								<div class="btn-group btn-group-sm" role="group" aria-label="Format du contenu">
									<button type="button" class="btn" :class="form.contentFormat === 'markdown' ? 'btn-primary' : 'btn-outline-secondary'" :aria-pressed="form.contentFormat === 'markdown'" :disabled="saving || converting" @click="switchContentFormat('markdown')">Markdown</button>
									<button type="button" class="btn" :class="form.contentFormat === 'rich_text' ? 'btn-primary' : 'btn-outline-secondary'" :aria-pressed="form.contentFormat === 'rich_text'" :disabled="saving || converting" @click="switchContentFormat('rich_text')">Éditeur riche</button>
								</div>
								<span v-if="converting" class="spinner-border spinner-border-sm ms-2" role="status" aria-label="Conversion en cours" />
							</div>
							<lms_localized_field v-if="form.contentFormat === 'rich_text'" v-model="form.content" label="Contenu" :locales="store.locales" mode="rich" :space-id="store.spaceId" />
							<lms_localized_field v-else v-model="form.contentMarkdown" label="Contenu Markdown" :locales="store.locales" mode="markdown" :space-id="store.spaceId" :preview-mermaid="true" />
						</div>
					</section>
				</div>

				<div class="mt-3">
				<lms_syntax_help />
				<section class="card mb-3">
					<div class="card-body">
						<h3 class="h6 mb-1">Note interne, non visible par l’utilisateur</h3>
						<p class="form-text">Une seule valeur commune à toutes les langues. Elle n’est jamais affichée sur les pages publiques.</p>
						<rich_text_editor v-model="form.keepNote" :media-space-id="store.spaceId" expandable />
					</div>
				</section>
			</div>
		</form>
	</section>
</template>

<script>
import LmsLocalizedField from './LmsLocalizedField.vue'
import LmsSyntaxHelp from './LmsSyntaxHelp.vue'
import LmsMultiPicker from './LmsMultiPicker.vue'
import { courseLabel as labelCourse, lessonLabel, statusIcon } from './lmsLabels.js'
import { RichTextEditor, Spinner, useUi } from '@tycms/api/v1'

export default {
	components: {
		lms_localized_field: LmsLocalizedField,
		lms_syntax_help: LmsSyntaxHelp,
		lms_multi_picker: LmsMultiPicker,
		rich_text_editor: RichTextEditor,
		spinner: Spinner,
	},
	setup() {
		return { ui: useUi() }
	},
	props: {
		lessonId: { type: Number, default: null },
		initialCourseId: { type: Number, default: null },
	},
	emits: ['close', 'saved'],
	data() {
		return {
			loading: false,
			saving: false,
			converting: false,
			richBackup: null,
			form: this.newForm(),
		}
	},
	computed: {
		store() { return this.ui.stores.useAdminLmsStore() },
		topicsForCourse() {
			return this.store.topics.filter(topic => topic.courseId === this.form.courseId)
		},
		courseOptions() {
			return this.store.courses.map(course => ({
				value: course.id,
				label: labelCourse(course, this.store.categories, this.store.spaceId, value => this.localized(value)),
			}))
		},
		topicOptions() {
			return this.topicsForCourse.map(topic => ({
				value: topic.id,
				label: `${statusIcon(topic.published)} ${this.localized(topic.title)}`,
			}))
		},
		requiredCandidates() {
			return this.store.lessons.filter(lesson => lesson.id !== this.form.id && lesson.published !== false)
		},
		requiredOptions() {
			return this.requiredCandidates.map(lesson => ({
				value: lesson.id,
				label: lessonLabel(lesson, this.store.topics, this.store.courses, this.store.categories, this.store.spaceId, value => this.localized(value)),
			}))
		},
		courseHeading() {
			const course = this.store.courses.find(candidate => candidate.id === this.form.courseId)
			return course
				? labelCourse(course, this.store.categories, this.store.spaceId, value => this.localized(value))
				: 'Aucun cours sélectionné'
		},
		topicHeading() {
			const topic = this.store.topics.find(candidate => candidate.id === this.form.topicId)
			return topic ? this.localized(topic.title) : ''
		},
	},
	async mounted() {
		if (this.store.spaceId === null) await this.store.load()
		if (this.lessonId) {
			this.loading = true
			const lesson = await this.store.readLesson(this.lessonId)
			this.loading = false
			if (lesson) {
				this.form = {
					id: lesson.id,
					courseId: lesson.courseId,
					topicId: lesson.topicId,
					title: lesson.title ?? {},
					slug: lesson.slug ?? '',
					videoUrl: lesson.videoUrl ?? '',
					content: lesson.content ?? {},
					contentMarkdown: lesson.contentMarkdown ?? {},
					contentFormat: lesson.contentType === 'rich_text' ? 'rich_text' : 'markdown',
					keepNote: lesson.keepNote ?? '',
					lessonType: lesson.lessonType ?? 'free',
					accessRoleId: lesson.accessRoleId ?? null,
					requiredLessonIds: lesson.requiredLessonIds ?? [],
					inAllLessons: lesson.inAllLessons === true,
					published: lesson.published === true,
					ordering: lesson.ordering ?? 0,
				}
			}
		}
	},
	methods: {
		newForm() {
			return { id: null, courseId: this.initialCourseId ?? null, topicId: null, title: {}, slug: '', videoUrl: '', content: {}, contentMarkdown: {}, contentFormat: 'markdown', keepNote: '', lessonType: 'free', accessRoleId: null, requiredLessonIds: [], inAllLessons: true, published: true, ordering: 0 }
		},
		localized(value) {
			if (typeof value === 'string') return value
			if (!value || typeof value !== 'object') return ''
			for (const locale of this.store.locales) if (value[locale]) return value[locale]
			return Object.values(value).find(text => typeof text === 'string' && text.trim() !== '') ?? ''
		},
		changeCourse() {
			this.form.topicId = this.topicsForCourse[0]?.id ?? null
			this.form.requiredLessonIds = []
		},
		async switchContentFormat(nextFormat) {
			if (nextFormat === this.form.contentFormat || this.converting) return
			const toMarkdown = nextFormat === 'markdown'
			const message = toMarkdown
				? 'Le passage en Markdown convertit le HTML actuel. Des styles, classes ou marqueurs peuvent être perdus. Continuer ?'
				: 'Le passage en éditeur riche convertit le Markdown actuel. Continuer ?'
			if (!await this.ui.askYesNoAsync(message)) return

			this.converting = true
			this.store.error = ''
			try {
				const localized = this.form.contentMarkdown ?? {}
				if (toMarkdown) {
					const converted = await this.convertLocalized(this.form.content, 'html_to_markdown')
					this.richBackup = {
						content: JSON.parse(JSON.stringify(this.form.content ?? {})),
						markdown: JSON.parse(JSON.stringify(converted)),
					}
					this.form.contentMarkdown = converted
				} else {
					const backupMatches = this.richBackup
						&& JSON.stringify(this.richBackup.markdown) === JSON.stringify(this.form.contentMarkdown ?? {})
					this.form.content = backupMatches
						? JSON.parse(JSON.stringify(this.richBackup.content))
						: await this.convertLocalized(localized, 'markdown_to_html')
				}
				this.form.contentFormat = nextFormat
			} catch (error) {
				this.store.error = error?.response?.data?.message || error?.message || 'La conversion du contenu a échoué.'
			} finally {
				this.converting = false
			}
		},
		async convertLocalized(source, direction) {
			const values = typeof source === 'string'
				? { [this.store.locales[0] ?? 'fr']: source }
				: (source && typeof source === 'object' && !Array.isArray(source) ? source : {})
			const result = {}
			for (const locale of this.store.locales) {
				const value = typeof values[locale] === 'string' ? values[locale] : ''
				if (value.trim() === '') {
					result[locale] = ''
					continue
				}
				const response = await this.ui.api.post('/administrator/api/markdown/convert', {
					data: { direction, content: value },
				})
				if (typeof response?.content !== 'string') {
					throw new Error('Réponse de conversion Markdown invalide.')
				}
				result[locale] = response.content
			}
			return result
		},
		async save(closeAfter) {
			if (!this.form.courseId) { this.store.error = 'Choisissez un cours.'; return }
			if (!this.form.topicId) { this.store.error = 'Choisissez un topic.'; return }
			this.saving = true
			const savedId = await this.store.saveLesson({
				id: this.form.id,
				courseId: this.form.courseId,
				topicId: this.form.topicId,
				title: this.form.title,
				slug: this.form.slug,
				videoUrl: this.form.videoUrl,
				content: this.form.content,
				contentMarkdown: this.form.contentMarkdown,
				keepNote: this.form.keepNote,
				contentType: this.form.contentFormat,
				lessonType: this.form.lessonType,
				accessRoleId: this.form.accessRoleId,
				requiredLessonIds: this.form.requiredLessonIds,
				inAllLessons: this.form.inAllLessons,
				published: this.form.published,
				ordering: this.form.ordering,
			})
			this.saving = false
			if (!savedId) return
			if (closeAfter) this.$emit('close')
			else {
				if (Number.isInteger(savedId)) this.form.id = savedId
				this.$emit('saved', this.form.id)
			}
		},
	},
}
</script>
