<template>
	<section class="form-editor">
		<header class="d-flex flex-wrap align-items-start gap-2 mb-3">
			<div class="flex-grow-1">
				<h1 class="h3 mb-1">{{ adminTitle || form.admin_title }}</h1>
				<div class="small text-body-secondary">
					<span v-if="draft">Brouillon v{{ draft.version_number }}</span>
					<span v-if="draft && published"> · </span>
					<span v-if="published">Publié v{{ published.version_number }}</span>
				</div>
			</div>
			<button v-if="form.can_read_responses" type="button" class="btn btn-outline-secondary"
				@click="$emit('open-responses')">Réponses</button>
			<button type="button" class="btn btn-outline-secondary esc" @click="close">Fermer</button>
			<button type="button" class="btn btn-outline-primary" :disabled="store.busy || !draft" @click="publish">Publier</button>
			<button type="button" class="btn btn-primary ctrl-s" :disabled="store.busy || !draft" @click="save">Enregistrer</button>
		</header>

		<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>
		<div v-if="message" class="alert alert-success" role="status">{{ message }}</div>

		<div v-if="!draft" class="alert alert-warning">
			<p class="mb-2">Ce formulaire n’a pas de brouillon : la version publiée est immuable.</p>
			<button type="button" class="btn btn-sm btn-primary" :disabled="!published || store.busy" @click="createDraft">
				Modifier la version publiée
			</button>
		</div>

		<div v-else-if="content" ref="workspaceBody" class="form-editor-workspace"
			:class="{ 'form-editor-workspace--resizing': resizingSidebar }"
			:style="{ '--form-sidebar-width': `${sidebarWidth}px` }">
			<div class="form-editor-sidebar">
				<nav class="form-editor-rail" aria-label="Sections de l’éditeur">
					<button v-for="tab in tabs" :key="tab.id" type="button" class="form-editor-tab"
						:class="{ 'form-editor-tab--active': activeTab === tab.id }" :title="tab.label"
						:aria-label="tab.label" :aria-pressed="activeTab === tab.id" @click="activeTab = tab.id">
						<i :class="tab.icon" aria-hidden="true"></i>
					</button>
				</nav>

				<div class="form-editor-panel">
					<div class="form-editor-panel-content">
						<FormStructurePanel v-if="activeTab === 'structure'" :content="content" :selected="selected"
							:types="store.types" :locale="locale"
							@select="selectNode"
							@add-page="addPage"
							@remove-page="removePage"
							@add-section="addSection"
							@remove-section="removeSection"
							@add-element="addElement"
							@remove-element="removeElement"
							@move-element="moveElement" />

						<FormPropertiesPanel v-else-if="activeTab === 'properties'" :selected="selected"
							:types="store.types" :locales="locales" :locale="locale" :space-id="form.space_id"
							:errors="validationErrors" />

						<FormSettingsPanel v-else-if="activeTab === 'settings'" :settings="content.settings"
							:automations="content.automations" :admin-title="adminTitle" :locales="locales"
							:locale="locale" :space-id="form.space_id"
							@update:admin-title="adminTitle = $event" />

						<FormConditionsPanel v-else-if="activeTab === 'conditions'" :content="content" :locale="locale"
							:errors="validationErrors" />
					</div>
				</div>
			</div>

			<div class="form-editor-resizer" role="separator" tabindex="0"
				aria-label="Largeur du panneau de gauche" title="Glisser pour agrandir le panneau"
				aria-orientation="vertical" :aria-valuenow="sidebarWidth" aria-valuemin="360"
				:aria-valuemax="sidebarMax"
				@pointerdown="startSidebarResize" @pointermove="moveSidebarResize"
				@pointerup="stopSidebarResize" @pointercancel="stopSidebarResize"
				@keydown="resizeSidebarWithKeyboard" />

			<FormPreviewPane class="form-editor-preview-slot" :content="content" :locale="locale"
				:preview-selected-id="selected?.node?.id ?? null" @select="onPreviewSelect" />
		</div>

		<div v-else class="py-3"><spinner /></div>
	</section>
</template>

<script>
import FormStructurePanel from './structure/FormStructurePanel.vue'
import FormPropertiesPanel from './FormPropertiesPanel.vue'
import FormSettingsPanel from './settings/FormSettingsPanel.vue'
import FormConditionsPanel from './FormConditionsPanel.vue'
import FormPreviewPane from './FormPreviewPane.vue'
import {
	captchaPlacement,
	createElement,
	createPage,
	createSection,
	ensureCaptchaWithSubmit,
	ensureQuestionTechnicalNames,
	findNode,
	moveElementAcrossSections,
	moveSubmitToLastPage,
} from './formStructure.js'

const sidebarWidthStorageKey = 'tycms.admin.forms.sidebarWidth'

function loadSidebarWidth() {
	try {
		const width = Number(window.localStorage.getItem(sidebarWidthStorageKey))
		return Number.isInteger(width) && width >= 360 && width <= 900 ? width : 460
	} catch (_) {
		return 460
	}
}

export default {
	emits: ['open-responses', 'close'],
	components: {
		FormStructurePanel,
		FormPropertiesPanel,
		FormSettingsPanel,
		FormConditionsPanel,
		FormPreviewPane,
	},
	data() {
		const sidebarWidth = loadSidebarWidth()

		return {
			content: null,
			adminTitle: '',
			selected: null,
			activeTab: 'structure',
			tabs: [
				{ id: 'structure', label: 'Structure', icon: 'fa-solid fa-sitemap' },
				{ id: 'properties', label: 'Propriétés', icon: 'fa-solid fa-sliders' },
				{ id: 'settings', label: 'Paramètres', icon: 'fa-solid fa-gear' },
				{ id: 'conditions', label: 'Conditions', icon: 'fa-solid fa-code-branch' },
			],
			syncing: false,
			dirty: false,
			message: '',
			sidebarWidth,
			preferredSidebarWidth: sidebarWidth,
			sidebarMax: 900,
			resizingSidebar: false,
			resizeOffset: 0,
		}
	},
	computed: {
		store() { return this.stores.useAdminFormsStore() },
		form() { return this.store.current?.form ?? {} },
		draft() { return this.store.current?.draft ?? null },
		published() { return this.store.current?.published ?? null },
		space() { return this.store.spaces.find(space => space.id === this.form.space_id) ?? null },
		locales() { return this.space?.languages ?? ['fr'] },
		locale() { return this.space?.default_locale ?? 'fr' },
		validationErrors() { return this.store.validation?.errors ?? [] },
	},
	watch: {
		content: {
			deep: true,
			handler() { if (!this.syncing) this.dirty = true },
		},
		adminTitle() {
			if (!this.syncing) this.dirty = true
		},
	},
	created() {
		// Initialiser avant le premier rendu : le template lit content.pages.
		this.syncFromStore()
	},
	mounted() {
		this.store.loadTypes()
		window.addEventListener('resize', this.updateSidebarBounds)
		this.updateSidebarBounds()
	},
	beforeUnmount() {
		window.removeEventListener('resize', this.updateSidebarBounds)
	},
	methods: {
		syncFromStore() {
			if (!this.draft) {
				this.content = null
				return
			}
			const selectedId = this.selected?.node?.id ?? null
			this.syncing = true
			this.selected = null
			this.adminTitle = this.form.admin_title ?? ''
			const content = JSON.parse(JSON.stringify(this.draft.content))
			// Réparer les brouillons antérieurs : nom technique manquant et
			// captcha séparé de son bouton. Le contenu réparé doit être
			// enregistré avant publication, d'où le drapeau « modifié ».
			// Les deux réparations sont exécutées : `||` court-circuiterait la
			// seconde dès que la première a modifié le contenu.
			const namesRepaired = ensureQuestionTechnicalNames(content)
			const captchaRepaired = ensureCaptchaWithSubmit(content)
			const repaired = namesRepaired || captchaRepaired
			this.content = content
			this.$nextTick(() => {
				this.syncing = false
				this.dirty = repaired
				if (selectedId) this.selected = findNode(this.content, selectedId)
			})
		},
		updateSidebarBounds() {
			const width = this.$refs.workspaceBody?.clientWidth ?? 0
			if (width <= 900) return
			this.sidebarMax = Math.max(360, Math.min(900, width - 332))
			this.sidebarWidth = Math.min(this.preferredSidebarWidth, this.sidebarMax)
		},
		saveSidebarWidth() {
			try { window.localStorage.setItem(sidebarWidthStorageKey, String(this.preferredSidebarWidth)) }
			catch (_) { /* La largeur reste utilisable pendant cette session. */ }
		},
		startSidebarResize(event) {
			if (event.button !== 0) return
			this.updateSidebarBounds()
			this.resizeOffset = event.clientX - this.$refs.workspaceBody.getBoundingClientRect().left - this.sidebarWidth
			this.resizingSidebar = true
			event.currentTarget.setPointerCapture(event.pointerId)
			event.preventDefault()
		},
		moveSidebarResize(event) {
			if (!this.resizingSidebar) return
			const width = event.clientX - this.$refs.workspaceBody.getBoundingClientRect().left - this.resizeOffset
			this.sidebarWidth = Math.max(360, Math.min(this.sidebarMax, Math.round(width)))
			this.preferredSidebarWidth = this.sidebarWidth
		},
		stopSidebarResize(event) {
			if (this.resizingSidebar) this.saveSidebarWidth()
			this.resizingSidebar = false
			if (event.currentTarget.hasPointerCapture(event.pointerId)) event.currentTarget.releasePointerCapture(event.pointerId)
		},
		resizeSidebarWithKeyboard(event) {
			const steps = { ArrowLeft: -20, ArrowRight: 20 }
			if (!(event.key in steps) && event.key !== 'Home' && event.key !== 'End') return
			event.preventDefault()
			this.updateSidebarBounds()
			const width = event.key === 'Home' ? 360 : event.key === 'End' ? this.sidebarMax : this.sidebarWidth + steps[event.key]
			this.sidebarWidth = Math.max(360, Math.min(this.sidebarMax, width))
			this.preferredSidebarWidth = this.sidebarWidth
			this.saveSidebarWidth()
		},
		onPreviewSelect(nodeId) {
			const target = findNode(this.content, nodeId)
			if (target) this.selectNode(target)
		},
		selectNode(target) {
			this.selected = target
			if (target) this.activeTab = 'properties'
		},
		addPage() {
			const page = createPage()
			this.content.pages.push(page)
			moveSubmitToLastPage(this.content)
			this.selectNode({ type: 'page', node: page, pageIndex: this.content.pages.length - 1 })
		},
		removePage(index) {
			this.content.pages.splice(index, 1)
			moveSubmitToLastPage(this.content)
			this.selected = null
		},
		addSection(page) {
			const section = createSection()
			page.sections.push(section)
			this.selectNode({
				type: 'section',
				node: section,
				pageIndex: this.content.pages.indexOf(page),
				sectionIndex: page.sections.length - 1,
			})
		},
		removeSection(page, index) {
			page.sections.splice(index, 1)
			this.selected = null
		},
		addElement({ section, typeId }) {
			const type = this.store.types.find(candidate => candidate.id === typeId)
			if (!type) return

			// Les éléments techniques sont uniques : sélectionner l'existant
			// plutôt que d'en créer un doublon que le validateur refuserait.
			if (typeId === 'form.technical.captcha' || typeId === 'form.technical.submit') {
				const existing = this.findElementByType(typeId)
				if (existing) {
					this.selectNode({
						type: 'element',
						node: existing.element,
						pageIndex: existing.pageIndex,
						sectionIndex: existing.sectionIndex,
						elementIndex: existing.elementIndex,
					})
					return
				}
			}

			const element = createElement(type)

			// Le captcha reste dans la section demandée lorsqu'elle est sur la
			// dernière page ; sinon, il rejoint la dernière section de la
			// dernière page avec le bouton pour conserver l'invariant.
			if (typeId === 'form.technical.captcha') {
				const placement = captchaPlacement(this.content, section)

				if (placement) {
					const submit = this.findElementByType('form.technical.submit')

					if (submit) {
						const oldIndex = submit.section.elements.indexOf(submit.element)
						if (oldIndex >= 0) submit.section.elements.splice(oldIndex, 1)
					}

					placement.section.elements.push(element)
					if (submit) placement.section.elements.push(submit.element)

					if (placement.moved) {
						this.message = 'Le captcha et le bouton de soumission ont été placés sur la dernière page.'
					}

					this.selectNode({
						type: 'element',
						node: element,
						pageIndex: placement.pageIndex,
						sectionIndex: placement.sectionIndex,
						elementIndex: placement.section.elements.length - (submit ? 2 : 1),
					})
					return
				}
			}

			section.elements.push(element)
			const pageIndex = this.content.pages.findIndex(page => page.sections.includes(section))
			const sectionIndex = pageIndex >= 0
				? this.content.pages[pageIndex].sections.indexOf(section)
				: 0
			this.selectNode({
				type: 'element',
				node: element,
				pageIndex,
				sectionIndex,
				elementIndex: section.elements.length - 1,
			})
		},
		findElementByType(type) {
			for (const [pageIndex, page] of (this.content?.pages ?? []).entries()) {
				for (const [sectionIndex, section] of (page.sections ?? []).entries()) {
					const elementIndex = (section.elements ?? []).findIndex(candidate => candidate.type === type)
					if (elementIndex >= 0) {
						return { page, section, element: section.elements[elementIndex], pageIndex, sectionIndex, elementIndex }
					}
				}
			}
			return null
		},
		removeElement({ section, index }) {
			section.elements.splice(index, 1)
			this.selected = null
		},
		moveElement({ section, index, delta }) {
			const element = section.elements[index]
			if (!element) return

			const moved = moveElementAcrossSections(this.content, section, index, delta)
			if (!moved) return

			// La sélection suit l'élément jusque dans sa nouvelle section/page.
			this.selected = findNode(this.content, element.id)
		},
		async save() {
			if (!this.content) return false
			this.message = ''
			if (await this.store.saveDraft(this.content, this.adminTitle)) {
				this.message = 'Brouillon enregistré.'
				this.syncFromStore()
				return true
			}
			return false
		},
		async createDraft() {
			if (await this.store.draftFromPublished()) this.syncFromStore()
		},
		async publish() {
			this.message = ''
			// Le preflight porte sur le brouillon stocké : une saisie non
			// enregistrée serait publiée dans son ancien état.
			if (this.dirty && !await this.save()) return
			const preflight = await this.store.runPreflight()
			if (!preflight) return
			if (!preflight.valid) {
				this.message = 'Le formulaire contient des erreurs : corrigez-les avant de publier.'
				return
			}
			if (preflight.unchanged) {
				this.message = this.publicationMessage('FORM_VERSION_UNCHANGED')
				return
			}

			const migration = preflight.migration

			if (!migration?.available) {
				const lines = [
					`Publier la version ${this.draft?.version_number ?? ''} ?`,
					'',
					'La migration des réponses est obligatoire, mais elle est indisponible :',
					...this.migrationReasons(migration),
					'',
					'Corrigez le formulaire ou les réponses concernées avant de publier.',
				]
				await this.askQuestion(lines.join('\n'), { close: 'Fermer' })
				return
			}

			if (!await this.confirmPublishMigration(preflight)) return

			const confirmations = migration.required_confirmations ?? []
			const code = await this.store.publish(preflight.content_hash, 'migrate', confirmations)
			this.message = this.publicationMessage(code)
			this.syncFromStore()
		},
		askQuestion(text, options) {
			return new Promise(resolve => this.showModaleQuestion(text, options, resolve))
		},
		migrationReasons(migration) {
			if (!migration) return ['- Aucun rapport de migration disponible.']

			const messages = {
				FORM_MIGRATION_VOLUME_LIMIT: '- Plus de 500 réponses : la migration synchrone est refusée.',
				FORM_MIGRATION_CONTEXT_UNSUPPORTED: '- La nouvelle version contient un champ de contexte ou des options dynamiques.',
				FORM_MIGRATION_EVALUATION_UNSUPPORTED: '- La version cible contient une évaluation ; sa migration sera livrée avec le lot Évaluation.',
				FORM_MIGRATION_REQUIRED_DEFAULT: '- Une nouvelle question obligatoire n’a pas de valeur par défaut valide.',
				FORM_MIGRATION_INCOMPATIBLE: '- Une ou plusieurs réponses sont incompatibles avec la nouvelle version.',
				FORM_MIGRATION_VERSION_UNAVAILABLE: '- Une version de réponse est introuvable.',
			}

			return (migration.reasons ?? []).map(reason => messages[reason] ?? `- ${reason}`)
		},
		async confirmPublishMigration(preflight) {
			const migration = preflight.migration
			const counts = migration.counts ?? { draft: 0, submitted: 0, total: 0 }
			const lines = [
				`Publier la version ${this.draft?.version_number ?? ''} et migrer les réponses ?`,
				'',
				`Brouillons : ${counts.draft}. Réponses soumises : ${counts.submitted}.`,
				'',
				'Les réponses seront rattachées à la nouvelle version.',
			]

			if ((migration.losses ?? []).length) {
				lines.push('', 'Questions supprimées dont les valeurs seront perdues :', ...this.lossLines(migration.losses))
			}

			if ((migration.hidden_cleared ?? []).length) {
				lines.push('', 'Les valeurs des questions devenues masquées seront effacées.')
			}

			lines.push('', 'Confirmer la publication et la migration ?')

			return await this.askQuestion(lines.join('\n'), {
				confirm: 'Publier et migrer',
				cancel: 'Annuler',
			}) === 'confirm'
		},
		lossLines(losses) {
			if (!losses.length) return ['- Aucune perte de question.']

			return losses.map(loss => {
				const label = this.localizedConditionLabel(loss.label) || loss.question_id
				const technical = loss.technical_name ? ` (${loss.technical_name})` : ''
				return `- ${label}${technical}`
			})
		},
		localizedConditionLabel(label) {
			if (typeof label === 'string') return label
			if (!label || typeof label !== 'object') return ''
			return typeof label[this.locale] === 'string' ? label[this.locale] : ''
		},
		publicationMessage(code) {
			return {
				FORM_PUBLISHED: 'Formulaire publié.',
				FORM_VERSION_UNCHANGED: 'Aucune modification depuis la version publiée.',
				FORM_PREFLIGHT_STALE: 'Le brouillon a changé ; relancez le contrôle de publication.',
				FORM_CONTENT_INVALID: 'Le contenu est invalide.',
				FORM_PUBLISH_OPTIONS_INVALID: 'Le mode de publication est invalide.',
				FORM_MIGRATION_VOLUME_LIMIT: 'Plus de 500 réponses : la migration est refusée. Publiez en conservant les réponses.',
				FORM_MIGRATION_CONTEXT_UNSUPPORTED: 'La migration est impossible avec un champ de contexte ou des options dynamiques.',
				FORM_MIGRATION_EVALUATION_UNSUPPORTED: 'La migration d’une version évaluée sera livrée avec le lot Évaluation.',
				FORM_MIGRATION_REQUIRED_DEFAULT: 'Une nouvelle question obligatoire n’a pas de valeur par défaut valide.',
				FORM_MIGRATION_INCOMPATIBLE: 'Des réponses sont incompatibles avec la nouvelle version.',
				FORM_MIGRATION_VERSION_UNAVAILABLE: 'Une version de réponse est introuvable.',
				FORM_MIGRATION_CONFIRMATION_REQUIRED: 'Les pertes de questions doivent être confirmées pour migrer.',
			}[code] ?? (this.store.error || 'La publication n’a pas abouti.')
		},
		async close() {
			this.$emit('close')
		},
		async canLeave() {
			return !this.dirty || await this.askYesNoAsync('Quitter sans enregistrer les modifications ?')
		},
	},
}
</script>

<style scoped>
.form-editor-workspace {
	display: grid;
	grid-template-columns: min(var(--form-sidebar-width, 460px), calc(100% - 332px)) 12px minmax(0, 1fr);
	min-height: calc(100vh - 130px);
	overflow: hidden;
	background: var(--bs-body-bg, #fff);
	border: 1px solid var(--bs-border-color, #d9e0e8);
	border-radius: .65rem;
}

.form-editor-workspace--resizing { cursor: col-resize; user-select: none; }

.form-editor-sidebar {
	display: flex;
	min-width: 0;
	min-height: 0;
	border-right: 1px solid var(--bs-border-color, #d9e0e8);
}

.form-editor-rail {
	display: flex;
	flex: none;
	flex-direction: column;
	align-items: center;
	gap: .25rem;
	width: 56px;
	padding: .5rem .25rem;
	background: var(--bs-tertiary-bg, #f4f6f8);
	border-right: 1px solid var(--bs-border-color, #d9e0e8);
}

.form-editor-tab {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 2.5rem;
	height: 2.5rem;
	padding: 0;
	border: 0;
	border-radius: .4rem;
	background: transparent;
	color: var(--bs-secondary-color, #48566b);
	font-size: 1.1rem;
}

.form-editor-tab:hover,
.form-editor-tab--active {
	background: var(--bs-primary-bg-subtle, #dceafc);
	color: var(--bs-primary, #0a58ca);
}

.form-editor-tab:focus-visible {
	outline: 2px solid var(--bs-primary, #0d6efd);
	outline-offset: 2px;
}

.form-editor-panel {
	width: calc(100% - 56px);
	min-height: 0;
	overflow: auto;
}

.form-editor-panel-content { padding: 1rem; }

.form-editor-resizer {
	position: relative;
	background: var(--bs-tertiary-bg, #e9eef5);
	cursor: col-resize;
	touch-action: none;
}

.form-editor-resizer::after {
	position: absolute;
	top: 50%;
	left: 50%;
	width: 3px;
	height: 48px;
	border-radius: 2px;
	background: var(--bs-secondary-color, #9ba9ba);
	content: '';
	transform: translate(-50%, -50%);
}

.form-editor-resizer:hover,
.form-editor-resizer:focus-visible {
	background: var(--bs-primary-bg-subtle, #dceafc);
}

.form-editor-resizer:focus-visible {
	outline: 2px solid var(--bs-primary, #0d6efd);
	outline-offset: -2px;
}

.form-editor-preview-slot {
	min-width: 0;
	min-height: 0;
	overflow: auto;
	background: var(--bs-tertiary-bg, #eef2f6);
}

@media (max-width: 900px) {
	.form-editor-workspace { grid-template-columns: 1fr; }
	.form-editor-resizer { display: none; }
	.form-editor-sidebar { min-height: 280px; border-right: 0; border-bottom: 1px solid var(--bs-border-color, #d9e0e8); }
	.form-editor-panel { max-height: 300px; }
	.form-editor-preview-slot { max-height: none; }
}
</style>
