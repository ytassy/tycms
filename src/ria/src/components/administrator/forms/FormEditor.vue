<template>
	<section class="form-editor">
		<header class="d-flex flex-wrap align-items-start gap-2 mb-3">
			<div class="flex-grow-1">
				<h1 class="h3 mb-1">{{ form.admin_title }}</h1>
				<div class="small text-body-secondary">
					<span v-if="draft">Brouillon v{{ draft.version_number }}</span>
					<span v-if="draft && published"> · </span>
					<span v-if="published">Publié v{{ published.version_number }}</span>
				</div>
			</div>
			<button type="button" class="btn btn-outline-secondary esc" @click="close">Fermer</button>
			<button type="button" class="btn btn-outline-secondary" :disabled="store.busy || !content"
				@click="openPreview">Aperçu</button>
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

		<div v-else-if="content" class="row g-3">
			<div class="col-lg-5">
				<div class="card">
					<div class="card-body">
						<div class="d-flex align-items-center justify-content-between mb-2">
							<h2 class="h5 mb-0">Structure</h2>
							<button type="button" class="btn btn-sm btn-outline-primary" @click="addPage">+ Page</button>
						</div>

						<div v-for="(page, pageIndex) in content.pages" :key="page.id" class="border rounded p-2 mb-2">
							<div class="d-flex align-items-center gap-1">
								<button type="button" class="btn btn-sm btn-link p-0 text-start flex-grow-1"
									@click="select({ type: 'page', node: page, pageIndex })">
									Page {{ pageIndex + 1 }} — {{ text(page.title) || '(sans titre)' }}
								</button>
								<button type="button" class="btn btn-sm btn-outline-secondary" @click="addSection(page)">+ Section</button>
								<button type="button" class="btn btn-sm btn-outline-danger" :disabled="content.pages.length < 2"
									@click="removePage(pageIndex)">×</button>
							</div>

							<div v-for="(section, sectionIndex) in page.sections" :key="section.id" class="ms-3 mt-2 ps-2 border-start">
								<div class="d-flex align-items-center gap-1">
									<button type="button" class="btn btn-sm btn-link p-0 text-start flex-grow-1"
										@click="select({ type: 'section', node: section, pageIndex, sectionIndex })">
										Section {{ sectionIndex + 1 }} — {{ text(section.title) || '(sans titre)' }}
									</button>
									<button type="button" class="btn btn-sm btn-outline-danger" :disabled="page.sections.length < 2"
										@click="removeSection(page, sectionIndex)">×</button>
								</div>

								<ul class="list-unstyled mb-1">
									<li v-for="(element, elementIndex) in section.elements" :key="element.id"
										class="d-flex align-items-center gap-1">
										<button type="button" class="btn btn-sm btn-link p-0 text-start flex-grow-1"
											:class="{ 'fw-bold': selected?.node?.id === element.id }"
											@click="select({ type: 'element', node: element, pageIndex, sectionIndex, elementIndex })">
											{{ typeLabel(element.type) }}
										</button>
										<button type="button" class="btn btn-sm btn-outline-secondary" :disabled="elementIndex === 0"
											@click="moveElement(section, elementIndex, -1)">↑</button>
										<button type="button" class="btn btn-sm btn-outline-secondary"
											:disabled="elementIndex === section.elements.length - 1"
											@click="moveElement(section, elementIndex, 1)">↓</button>
										<button type="button" class="btn btn-sm btn-outline-danger"
											:disabled="element.type === 'form.technical.submit'"
											@click="removeElement(section, elementIndex)">×</button>
									</li>
								</ul>

								<div class="d-flex gap-1">
									<select v-model="newTypes[section.id]" class="form-select form-select-sm">
										<option value="">Ajouter un élément…</option>
										<option v-for="type in store.types" :key="type.id" :value="type.id">{{ type.label }}</option>
									</select>
									<button type="button" class="btn btn-sm btn-outline-primary" :disabled="!newTypes[section.id]"
										@click="addElement(section)">+</button>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<div class="col-lg-7">
				<div class="card">
					<div class="card-body">
						<h2 class="h5">Inspecteur</h2>
						<p v-if="!selected" class="text-body-secondary mb-0">Sélectionnez une page, une section ou un élément.</p>

						<template v-else-if="selected.type === 'page'">
							<LocalizedTextField v-model="selected.node.title" label="Titre de la page"
								:locales="locales" :locale="locale" :space-id="form.space_id" :max-length="500" />
						</template>

						<template v-else-if="selected.type === 'section'">
							<LocalizedTextField v-model="selected.node.title" label="Titre de la section"
								:locales="locales" :locale="locale" :space-id="form.space_id" :max-length="500" />
							<div class="form-check mt-2">
								<input id="form-section-show-title" v-model="selected.node.show_title" class="form-check-input" type="checkbox">
								<label class="form-check-label" for="form-section-show-title">Afficher le titre</label>
							</div>
						</template>

						<template v-else>
							<div class="mb-2">
								<span class="badge text-bg-secondary">{{ typeLabel(selected.node.type) }}</span>
								<span class="small text-body-secondary ms-2">{{ selected.node.id }}</span>
							</div>

							<template v-if="selected.node.kind === 'static'">
								<LocalizedTextField v-if="selectedType?.content_key === 'content'" v-model="selected.node.content"
									label="Contenu" mode="textarea" :locales="locales" :locale="locale"
									:space-id="form.space_id" :max-length="20000" />
								<div v-if="selected.node.type === 'form.static.heading'" class="mt-2">
									<label class="form-label" for="form-heading-level">Niveau</label>
									<select id="form-heading-level" v-model="selected.node.config.level" class="form-select">
										<option value="h2">h2</option>
										<option value="h3">h3</option>
										<option value="h4">h4</option>
									</select>
								</div>
								<div v-if="selected.node.type === 'form.static.separator'" class="mt-2">
									<label class="form-label" for="form-separator-spacing">Marge</label>
									<select id="form-separator-spacing" v-model="selected.node.config.spacing" class="form-select">
										<option value="small">Petite</option>
										<option value="medium">Moyenne</option>
										<option value="large">Grande</option>
									</select>
								</div>
							</template>

							<template v-else-if="selected.node.kind === 'question'">
								<LocalizedTextField v-model="selected.node.label" label="Intitulé"
									:locales="locales" :locale="locale" :space-id="form.space_id" :max-length="500" />
								<LocalizedTextField v-model="selected.node.help" label="Aide" mode="textarea"
									:locales="locales" :locale="locale" :space-id="form.space_id" :max-length="5000" />
								<div class="form-check mt-2">
									<input id="form-question-required" v-model="selected.node.required" class="form-check-input" type="checkbox">
									<label class="form-check-label" for="form-question-required">Réponse obligatoire</label>
								</div>

								<div class="row g-2 mt-1">
									<div v-if="hasConfig('max_length')" class="col-sm-4">
										<label class="form-label" for="form-max-length">Longueur maximale</label>
										<input id="form-max-length" v-model.number="selected.node.config.max_length" type="number" min="1" class="form-control">
									</div>
									<template v-if="selected.node.type === 'form.question.number'">
										<div class="col-sm-4">
											<label class="form-label" for="form-number-integer">Entier</label>
											<select id="form-number-integer" v-model="selected.node.config.integer" class="form-select">
												<option :value="false">Non</option>
												<option :value="true">Oui</option>
											</select>
										</div>
									</template>
								</div>

								<div v-if="hasOptions" class="mt-3">
									<h3 class="h6">Options</h3>
									<div v-if="selected.node.config.options_source?.mode === 'automation'" class="alert alert-info py-2">
										Options préparées par le scénario « {{ selected.node.config.options_source.scenario_key }} ».
									</div>
									<template v-else>
										<div v-for="(option, optionIndex) in selected.node.config.options_source.options" :key="optionIndex"
											class="d-flex gap-1 mb-1">
											<input v-model="option.value" class="form-control form-control-sm" placeholder="valeur" aria-label="Valeur de l’option">
											<input v-model="option.label" class="form-control form-control-sm" placeholder="libellé" aria-label="Libellé de l’option">
											<label class="form-check form-check-inline mb-0 align-self-center">
												<input v-model="option.disabled" class="form-check-input" type="checkbox">
												<span class="form-check-label small">Désactivée</span>
											</label>
											<button type="button" class="btn btn-sm btn-outline-danger" @click="selected.node.config.options_source.options.splice(optionIndex, 1)">×</button>
										</div>
										<button type="button" class="btn btn-sm btn-outline-secondary" @click="addOption">+ Option</button>
									</template>
								</div>
							</template>

							<template v-else-if="selected.node.kind === 'technical'">
								<LocalizedTextField v-model="selected.node.config.label" label="Libellé du bouton"
									:locales="locales" :locale="locale" :space-id="form.space_id" :max-length="500" />
								<div class="mt-2">
									<label class="form-label" for="form-submit-variant">Variante</label>
									<select id="form-submit-variant" v-model="selected.node.config.variant" class="form-select">
										<option value="primary">Principale</option>
										<option value="secondary">Secondaire</option>
									</select>
								</div>
							</template>
						</template>

						<div v-if="validationErrors.length" class="alert alert-danger mt-3" role="alert">
							<div v-for="error in validationErrors" :key="error.path + error.code">
								{{ error.path }} : {{ error.code }}
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<div v-else class="py-3"><spinner /></div>

		<div v-if="previewOpen" class="modal d-block" tabindex="-1" role="dialog" aria-modal="true"
			aria-labelledby="form-preview-title">
			<div class="modal-dialog modal-lg modal-dialog-scrollable">
				<div class="modal-content">
					<div class="modal-header">
						<h2 id="form-preview-title" class="modal-title h5">
							Aperçu — {{ form.admin_title }}
							<span v-if="previewData?.is_draft" class="badge text-bg-primary ms-2">Brouillon</span>
						</h2>
						<button type="button" class="btn-close esc" aria-label="Fermer" @click="closePreview"></button>
					</div>
					<div class="modal-body">
						<div v-if="previewData?.available === false" class="alert alert-warning mb-0" role="status">
							L’aperçu est indisponible ({{ previewData.code }}).
						</div>
						<UserFormRenderer v-else-if="previewData?.available" v-model="previewAnswers"
							:content="previewData.content" mode="preview" />
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-outline-secondary esc" @click="closePreview">Fermer</button>
					</div>
				</div>
			</div>
		</div>
		<div v-if="previewOpen" class="modal-backdrop show"></div>
	</section>
</template>

<script>
import LocalizedTextField from '../../common/LocalizedTextField.vue'
import UserFormRenderer from '../../features/form/UserFormRenderer.vue'
import { selectLocalizedText } from '../../common/localizedText.js'

export default {
	components: { LocalizedTextField, UserFormRenderer },
	data() {
		return {
			content: null,
			selected: null,
			newTypes: {},
			syncing: false,
			dirty: false,
			message: '',
			previewOpen: false,
			previewData: null,
			previewAnswers: {},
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
		selectedType() { return this.store.types.find(type => type.id === this.selected?.node?.type) ?? null },
		hasOptions() { return (this.selectedType?.max_options ?? 0) > 0 },
		validationErrors() { return this.store.validation?.errors ?? [] },
	},
	watch: {
		content: {
			deep: true,
			handler() { if (!this.syncing) this.dirty = true },
		},
	},
	created() {
		// Initialiser avant le premier rendu : le template lit content.pages.
		this.syncFromStore()
	},
	mounted() {
		this.store.loadTypes()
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
			this.content = JSON.parse(JSON.stringify(this.draft.content))
			this.$nextTick(() => {
				this.syncing = false
				this.dirty = false
				if (selectedId) this.reselect(selectedId)
			})
		},
		/** Retrouve le nœud sélectionné après un rechargement du brouillon. */
		reselect(nodeId) {
			for (const [pageIndex, page] of this.content.pages.entries()) {
				if (page.id === nodeId) {
					this.selected = { type: 'page', node: page, pageIndex }
					return
				}
				for (const [sectionIndex, section] of page.sections.entries()) {
					if (section.id === nodeId) {
						this.selected = { type: 'section', node: section, pageIndex, sectionIndex }
						return
					}
					const elementIndex = section.elements.findIndex(element => element.id === nodeId)
					if (elementIndex >= 0) {
						this.selected = { type: 'element', node: section.elements[elementIndex], pageIndex, sectionIndex, elementIndex }
						return
					}
				}
			}
			this.selected = null
		},
		text(value) { return selectLocalizedText(value, this.locale) },
		typeLabel(typeId) {
			return this.store.types.find(type => type.id === typeId)?.label ?? typeId
		},
		hasConfig(key) {
			return Object.prototype.hasOwnProperty.call(this.selected?.node?.config ?? {}, key)
		},
		select(target) { this.selected = target },
		addPage() {
			const page = this.newPage()
			this.content.pages.push(page)
			this.moveSubmitToLastPage()
			this.select({ type: 'page', node: page, pageIndex: this.content.pages.length - 1 })
		},
		removePage(index) {
			this.content.pages.splice(index, 1)
			this.moveSubmitToLastPage()
			this.selected = null
		},
		/** Le bouton de soumission vit toujours sur la dernière page. */
		moveSubmitToLastPage() {
			const lastPage = this.content.pages[this.content.pages.length - 1]
			if (!lastPage) return
			const lastSection = lastPage.sections[lastPage.sections.length - 1]
			if (!lastSection) return

			let submit = null

			for (const page of this.content.pages) {
				for (const section of page.sections) {
					const index = section.elements.findIndex(element => element.type === 'form.technical.submit')
					if (index < 0) continue
					if (section === lastSection) return
					submit = section.elements.splice(index, 1)[0]
					break
				}
				if (submit) break
			}

			if (submit) lastSection.elements.push(submit)
		},
		addSection(page) {
			const section = this.newSection()
			page.sections.push(section)
			this.select({ type: 'section', node: section, pageIndex: this.content.pages.indexOf(page), sectionIndex: page.sections.length - 1 })
		},
		removeSection(page, index) {
			page.sections.splice(index, 1)
			this.ensureSubmit()
			this.selected = null
		},
		/** Recrée un bouton si la section supprimée portait le seul existant. */
		ensureSubmit() {
			const exists = this.content.pages.some(page => page.sections.some(section =>
				section.elements.some(element => element.type === 'form.technical.submit')))

			if (exists) {
				this.moveSubmitToLastPage()
				return
			}

			const lastPage = this.content.pages[this.content.pages.length - 1]
			const lastSection = lastPage?.sections[lastPage.sections.length - 1]
			const type = this.store.types.find(candidate => candidate.id === 'form.technical.submit')

			if (lastSection && type) lastSection.elements.push(this.newElement(type))
		},
		addElement(section) {
			const typeId = this.newTypes[section.id]
			const type = this.store.types.find(candidate => candidate.id === typeId)
			if (!type) return
			const element = this.newElement(type)
			section.elements.push(element)
			delete this.newTypes[section.id]
			this.select({ type: 'element', node: element, sectionIndex: section.elements.length - 1 })
		},
		removeElement(section, index) {
			section.elements.splice(index, 1)
			this.selected = null
		},
		moveElement(section, index, delta) {
			const target = index + delta
			if (target < 0 || target >= section.elements.length) return
			const [element] = section.elements.splice(index, 1)
			section.elements.splice(target, 0, element)
		},
		addOption() {
			const source = this.selected.node.config.options_source
			if (!source || source.mode !== 'static') return
			source.options.push({ value: '', label: '', disabled: false })
		},
		newPage() {
			return { id: crypto.randomUUID(), kind: 'page', title: '', sections: [this.newSection()] }
		},
		newSection() {
			return { id: crypto.randomUUID(), kind: 'section', title: '', show_title: false, elements: [] }
		},
		newElement(type) {
			const element = {
				id: crypto.randomUUID(),
				kind: type.kind,
				type: type.id,
				config: JSON.parse(JSON.stringify(type.default_config ?? {})),
				ui: [],
			}
			if (type.kind === 'static') {
				if (type.content_key === 'content') element.content = ''
				element.help = ''
			}
			if (type.kind === 'question') {
				element.label = ''
				element.help = ''
				element.required = false
				element.default = null
				element.validation = []
			}
			return element
		},
		async save() {
			if (!this.content) return false
			this.message = ''
			if (await this.store.saveDraft(this.content)) {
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
			if (!await this.askYesNoAsync('Publier cette version ? Les réponses existantes resteront sur leur version actuelle.')) return
			const code = await this.store.publish(preflight.content_hash)
			this.message = this.publicationMessage(code)
			this.syncFromStore()
		},
		publicationMessage(code) {
			return {
				FORM_PUBLISHED: 'Formulaire publié.',
				FORM_VERSION_UNCHANGED: 'Aucune modification depuis la version publiée.',
				FORM_PREFLIGHT_STALE: 'Le brouillon a changé ; relancez le contrôle de publication.',
				FORM_CONTENT_INVALID: 'Le contenu est invalide.',
			}[code] ?? (this.store.error || 'La publication n’a pas abouti.')
		},
		async openPreview() {
			// L'aperçu projette le brouillon stocké : enregistrer d'abord évite
			// de montrer une version antérieure à la saisie en cours.
			if (this.dirty && !await this.save()) return
			const data = await this.store.preview()
			if (!data) return
			this.previewData = data
			this.previewAnswers = JSON.parse(JSON.stringify(data.initial_answers ?? {}))
			this.previewOpen = true
		},
		closePreview() { this.previewOpen = false },
		async close() {
			if (this.dirty && !await this.askYesNoAsync('Fermer sans enregistrer les modifications ?')) return
			this.store.close()
		},
	},
}
</script>

<style scoped>
.form-editor :deep(.form-check-input) { margin-top: .2rem; }
</style>
