<template>
	<div :class="['rich-text-editor', { saving, saved }]">
		<button v-if="expandable" type="button" class="btn btn-outline-secondary btn-sm mb-2" :disabled="!editor" @click="toggleFullscreen">
			<i class="fa-solid fa-expand" aria-hidden="true"></i> Plein écran
		</button>
		<button v-if="canUseAi" type="button" class="btn btn-outline-primary btn-sm mb-2 ms-2" :disabled="!editor || disabled" @click="openAiChat">
			<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Corriger avec l’IA
		</button>
		<div ref="editorHost" class="rich-text-editor-host" />
		<MediaPicker :visible="mediaPickerVisible" :space-id="mediaSpaceId" @select="insertSelectedMedia" @close="closeMediaPicker" />
		<modal :visible="aiChatVisible" width="1000px" max-height="calc(100vh - 8rem)" :large-body="true" :closable="true" :z-index="1100" @close="closeAiChat">
			<template #header>Correction avec l’IA</template>
			<template #body>
				<ai_chat :space-id="mediaSpaceId" use-case="proofreading" :custom-tools="aiChatTools"
					:system-prompt="aiSystemPrompt" :initial-draft="aiInitialDraft" embedded />
			</template>
			<template #footer>
				<div class="tal"><button class="btn btn-primary" @click="closeAiChat">Fermer</button></div>
			</template>
		</modal>
		<modal :visible="cleanupVisible" width="640px" :closable="true" :z-index="1100" @close="closeCleanup">
			<template #header>Nettoyer le contenu collé</template>
			<template #body>
				<p class="text-muted small">
					Ces corrections s’appliquent à tout le contenu de l’éditeur. Ctrl+Z annule l’ensemble.
				</p>
				<div v-for="rule in cleanupRules" :key="rule.id" class="form-check mb-3">
					<input :id="`cleanup-${cleanupUid}-${rule.id}`" v-model="cleanupOptions[rule.id]"
						type="checkbox" class="form-check-input">
					<label class="form-check-label" :for="`cleanup-${cleanupUid}-${rule.id}`">
						{{ rule.label }}
						<span class="d-block text-muted small">{{ rule.hint }}</span>
					</label>
				</div>
				<div v-if="externalImages > 0" class="alert alert-warning py-2 mb-0">
					{{ externalImages }} image{{ externalImages > 1 ? 's' : '' }} externe{{ externalImages > 1 ? 's' : '' }} :
					seules les images de la médiathèque (<code>/medias/</code>) sont conservées à l’enregistrement.
					Utilisez « Médias du site » pour les remplacer.
				</div>
			</template>
			<template #footer>
				<div class="tal">
					<button type="button" class="btn btn-outline-secondary me-2" @click="closeCleanup">Annuler</button>
					<button type="button" class="btn btn-primary" :disabled="!hasCleanupSelection" @click="applyCleanup">Nettoyer</button>
				</div>
			</template>
		</modal>
		<modal :visible="noticeVisible" width="460px" :closable="true" :z-index="1100" @close="closeNotice">
			<template #header>Tableaux</template>
			<template #body><p class="mb-0">{{ noticeText }}</p></template>
			<template #footer>
				<div class="tal"><button type="button" class="btn btn-primary" @click="closeNotice">Fermer</button></div>
			</template>
		</modal>
	</div>
</template>

<script>
import { Jodit } from 'jodit'
import 'jodit/es2021/jodit.min.css'
import 'jodit/esm/plugins/all.js'
import fr from 'jodit/esm/langs/fr.js'
import MediaPicker from '../MediaPicker.vue'
import { mediaEntryHtml } from './richTextMedia.js'
import { richTextColorPalette } from './richTextColors.js'
import {
	CONTENT_CLEANUP_RULES, DEFAULT_CLEANUP_OPTIONS, cleanRichText, countExternalImages, countTables, formatTables,
} from './richTextCleanup.js'
import { resolveTemplatePalette } from '../templateColorPalette.js'
import { createHtmlContentTools } from '../ai/aiTools.js'

Jodit.lang.fr = fr

const aiSystemPrompt = 'Tu aides à corriger le contenu HTML d’un éditeur. Utilise get_content pour lire la version actuelle avant de proposer une modification. Pour appliquer une correction, appelle replace_content avec le HTML complet corrigé.'
const aiInitialDraft = 'Corrige les fautes d\'orthographe et de grammaire.'
const fontSizeFormats = ['50%', '60%', '70%', '80%', '90%', '110%', '120%', '130%', '140%', '150%', '160%', '0.7em', '0.8em', '0.9em', '1em', '1.1em', '1.2em', '1.3em', '1.4em', '1.5em', '1.6em', '1.7em']

const cleanPasteIcon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M20 4l-8 8"/><path fill="none" d="M12 12l-2 2"/><path fill="none" d="M10 14l-1 1c-1.4 1.4-2.6 3.2-3.2 5.2 2-.6 3.8-1.8 5.2-3.2l1-1z"/></svg>'
const formatTablesIcon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect fill="none" x="3" y="4" width="18" height="16" rx="1.5"/><path fill="none" d="M3 9.5h18M3 14.5h18M9 4v16M15 4v16" stroke-width="1.8"/></svg>'
const siteMediaIcon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect fill="none" x="3" y="4" width="18" height="16" rx="2"/><circle fill="none" cx="8.5" cy="9" r="1.5"/><path fill="none" d="M21 15l-5-5L5 20"/></svg>'

export default {
	components: { MediaPicker },
	props: {
		modelValue: { type: String, default: '' },
		saving: { type: Boolean, default: false },
		saved: { type: Boolean, default: false },
		disabled: { type: Boolean, default: false },
		expandable: { type: Boolean, default: false },
		mediaSpaceId: { type: [Number, String], default: null },
		showAiButton: { type: Boolean, default: true },
	},
	emits: ['update:modelValue'],

	data() {
		return { editor: null, unmounted: false, syncing: false, mediaPickerVisible: false, mediaBookmark: null,
			templateColors: [], aiChatVisible: false, aiChatTools: [], aiSystemPrompt, aiInitialDraft,
			cleanupVisible: false, cleanupRules: CONTENT_CLEANUP_RULES, cleanupUid: Math.random().toString(36).slice(2),
			cleanupOptions: { ...DEFAULT_CLEANUP_OPTIONS }, externalImages: 0,
			noticeVisible: false, noticeText: '' }
	},
	computed: {
		canSelectMedia() {
			return Boolean(this.mediaSpaceId && (this.acl.hasGlobalPermission('MEDIA_READ', this.mediaSpaceId)
				|| this.acl.hasGlobalPermission('MEDIA_CRUD', this.mediaSpaceId)))
		},
		canUseAi() {
			return Boolean(this.showAiButton && this.mediaSpaceId && this.acl.hasGlobalPermission('AI_USE', this.mediaSpaceId))
		},
		hasCleanupSelection() {
			return Object.values(this.cleanupOptions).some(Boolean)
		},
	},

	mounted() {
		const host = this.$refs.editorHost
		if (!host) return

		// Même palette pour toutes les instances, à partir du bootstrap de la template courante.
		const templateColors = this.conf.getTemplateColors()
		const palette = richTextColorPalette(templateColors, resolveTemplatePalette(this.$el, templateColors))
		this.templateColors = palette.templateEntries
		for (const variable of palette.variables) this.$el.style.setProperty(variable.name, variable.value)

		const templateButtons = palette.templateEntries.length ? ['templateColor', 'templateBackground'] : []
		const insertButtons = ['link', 'unlink', 'anchor', 'image', ...(this.canSelectMedia ? ['siteMedia'] : []), 'video', 'table', 'formatTables', 'hr']

		const controls = {
			// Même liste de tailles que l’ancien éditeur : le sanitizer PHP ne
			// conserve que ces valeurs sur les spans.
			fontsize: {
				...Jodit.defaultOptions.controls.fontsize,
				component: 'select',
				list: fontSizeFormats,
				childTemplate: (editor, key, value) => value,
				textTemplate: (editor, value) => value,
			},
			paragraph: {
				...Jodit.defaultOptions.controls.paragraph,
				component: 'select',
				list: {
					p: 'Paragraphe',
					h1: 'Titre 1',
					h2: 'Titre 2',
					h3: 'Titre 3',
					h4: 'Titre 4',
					blockquote: 'Citation',
					pre: 'Code',
				},
			},
			siteMedia: {
				name: 'siteMedia', icon: 'siteMedia', tooltip: 'Insérer un média de cet espace',
				exec: editor => this.openMediaPicker(editor),
			},
			cleanPaste: {
				name: 'cleanPaste', icon: 'cleanPaste', tooltip: 'Nettoyer un contenu collé',
				exec: () => this.openCleanup(),
			},
			formatTables: {
				name: 'formatTables', icon: 'formatTables', tooltip: 'Uniformiser les tableaux',
				exec: () => this.applyTableFormat(),
			},
		}
		if (palette.templateEntries.length) {
			controls.templateColor = {
				name: 'templateColor', icon: 'palette', tooltip: 'Couleur de template',
				popup: (editor, current, close) => this.buildTemplateColorPopup(editor, close, 'color'),
			}
			controls.templateBackground = {
				name: 'templateBackground', icon: 'brush', tooltip: 'Surlignage de template',
				popup: (editor, current, close) => this.buildTemplateColorPopup(editor, close, 'backgroundColor'),
			}
		}

		const buttons = [
			{ group: 'tycms-style', buttons: ['bold', 'italic', 'underline', 'strikethrough', 'superscript', 'subscript'] },
			'---',
			{ group: 'tycms-format', buttons: ['align', 'paragraph', 'fontsize'] },
			'---',
			{ group: 'tycms-list', buttons: ['ul', 'ol', 'indent', 'outdent'] },
			'---',
			{ group: 'tycms-insert', buttons: insertButtons },
			'---',
			{ group: 'tycms-color', buttons: ['brush', ...templateButtons] },
			'---',
			{ group: 'tycms-search', buttons: ['find', 'symbols'] },
			'---',
			{ group: 'tycms-history', buttons: ['undo', 'redo'] },
			'---',
			{ group: 'tycms-view', buttons: ['source', 'fullsize'] },
			'---',
			{ group: 'tycms-tools', buttons: ['cleanPaste', 'eraser'] },
		]

		const editor = Jodit.make(host, {
			language: 'fr',
			height: 'auto',
			minHeight: 220,
			maxHeight: 800,
			iframe: false,
			className: 'tycms-jodit',
			editorClassName: 'tycms-rich-text-content',
			toolbarSticky: false,
			toolbarInline: true,
			// Le mode source doit rester autonome : Ace et js-beautify sont chargés
			// depuis cdnjs par défaut, ce que la CSP du CMS bloque.
			sourceEditor: 'area',
			beautifyHTML: false,
			toolbarInlineForSelection: true,
			showCharsCounter: true,
			showWordsCounter: true,
			showXPathInStatusbar: false,
			hidePoweredByJodit: true,
			buttons,
			buttonsMD: buttons,
			buttonsSM: buttons,
			buttonsXS: buttons,
			colors: palette.nativeColors,
			controls,
			extraIcons: {
				siteMedia: siteMediaIcon,
				cleanPaste: cleanPasteIcon,
				formatTables: formatTablesIcon,
			},
			disablePlugins: ['ai-assistant', 'speech-recognize'],
			cleanHTML: {
				allowTags: false,
				denyTags: 'script,object,embed',
				allowedStyles: false,
				replaceOldTags: false,
				removeEmptyElements: false,
				sandboxIframesInContent: false,
			},
		})

		if (this.unmounted) {
			editor.destruct()
			return
		}

		this.editor = editor
		// Jodit n’utilise pas l’option `value` avec une cible div : appliquer le
		// contenu initial avant d’écouter les changements.
		editor.value = this.modelValue ?? ''
		editor.setReadOnly(this.disabled)
		editor.e.on('change', (value) => {
			if (this.syncing || this.unmounted || this.disabled) return
			if (value !== this.modelValue) this.$emit('update:modelValue', value)
		})
		editor.e.on('keydown', (event) => {
			if (!event.ctrlKey || event.key?.toLowerCase() !== 's') return
			event.preventDefault()
			event.stopPropagation()
			document.querySelector('.ctrl-s:not(:disabled)')?.click()
		})
	},

	watch: {
		modelValue(value) {
			if (!this.editor || value === this.editor.value) return
			this.syncing = true
			this.editor.value = value ?? ''
			this.syncing = false
		},
		disabled(value) {
			this.editor?.setReadOnly(value)
		},
	},

	methods: {
		buildTemplateColorPopup(editor, close, property) {
			const popup = document.createElement('div')
			popup.className = 'tycms-template-colors'
			for (const entry of this.templateColors) {
				const button = document.createElement('button')
				button.type = 'button'
				button.className = 'tycms-template-color'
				button.title = entry.label
				button.setAttribute('aria-label', entry.label)
				button.style.backgroundColor = entry.preview
				button.addEventListener('click', () => {
					editor.s.commitStyle({ attributes: { style: { [property]: entry.value } } })
					editor.synchronizeValues()
					close()
				})
				popup.appendChild(button)
			}
			return popup
		},
		replaceAll(html) {
			const editor = this.editor
			if (!editor) return
			editor.focus()
			editor.s.select(editor.editor, true)
			editor.s.insertHTML(html)
			editor.synchronizeValues()
			this.$emit('update:modelValue', editor.value)
		},
		openAiChat() {
			if (!this.canUseAi || this.disabled || !this.editor) return
			this.aiChatTools = createHtmlContentTools({
				read: () => this.editor?.value ?? '',
				write: html => this.replaceAll(html),
				canWrite: () => Boolean(this.editor && !this.disabled),
				mode: 'review',
			})
			this.aiChatVisible = true
		},
		closeAiChat() { this.aiChatVisible = false },
		openCleanup() {
			if (this.disabled || !this.editor) return
			const container = document.createElement('div')
			container.innerHTML = this.editor.value
			this.externalImages = countExternalImages(container)
			this.cleanupVisible = true
		},
		closeCleanup() { this.cleanupVisible = false },
		closeNotice() { this.noticeVisible = false },
		applyCleanup() {
			if (!this.hasCleanupSelection || this.disabled || !this.editor) return
			const container = document.createElement('div')
			container.innerHTML = this.editor.value
			cleanRichText(container, this.cleanupOptions)
			this.replaceAll(container.innerHTML)
			this.closeCleanup()
		},
		applyTableFormat() {
			if (this.disabled || !this.editor) return
			const container = document.createElement('div')
			container.innerHTML = this.editor.value
			if (countTables(container) === 0) {
				this.noticeText = 'Ce contenu ne contient aucun tableau à uniformiser.'
				this.noticeVisible = true
				return
			}
			formatTables(container)
			this.replaceAll(container.innerHTML)
		},
		openMediaPicker(editor) {
			if (this.disabled || !this.canSelectMedia) return
			this.mediaBookmark = editor.s.save()
			this.mediaPickerVisible = true
		},
		insertSelectedMedia(entry) {
			if (this.disabled || !this.canSelectMedia || !this.editor) return
			const html = mediaEntryHtml(entry)
			if (!html) return
			const editor = this.editor
			const bookmark = this.mediaBookmark
			this.mediaPickerVisible = false
			this.mediaBookmark = null
			editor.focus()
			try {
				if (bookmark) editor.s.restore()
				editor.s.insertHTML(html)
				editor.synchronizeValues()
				this.$emit('update:modelValue', editor.value)
			} catch (error) {
				console.error('TyCMS Jodit:', error)
			}
		},
		closeMediaPicker() {
			// Annulation : retirer les marqueurs de sélection Jodit du contenu.
			if (this.mediaBookmark && this.editor) {
				try { this.editor.s.restore() } catch (error) { console.error('TyCMS Jodit:', error) }
			}
			this.mediaPickerVisible = false
			this.mediaBookmark = null
		},
		toggleFullscreen() {
			this.editor?.toggleFullSize()
		},
	},

	beforeUnmount() {
		this.unmounted = true
		this.editor?.destruct()
		this.editor = null
	},
}
</script>

<style scoped>
.rich-text-editor {
	border: 2px solid transparent;
	border-radius: var(--bs-border-radius);
}

.rich-text-editor.saving { border-color: var(--bs-primary); }
.rich-text-editor.saved { border-color: var(--bs-success); }
</style>

<style>
/* Thème Jodit aligné sur l’administration Bootstrap. */
.rich-text-editor {
	--jd-color-border: var(--bs-border-color);
	--jd-color-text: var(--bs-body-color);
	--jd-color-icon: var(--bs-body-color);
	--jd-color-placeholder: var(--bs-secondary-color);
	--jd-color-background-default: var(--bs-body-bg);
	--jd-color-background-light-gray: var(--bs-tertiary-bg);
	--jd-color-background-gray: var(--bs-secondary-bg);
	--jd-color-background-button-hover: var(--bs-tertiary-bg);
	--jd-color-background-selection: var(--bs-primary-bg-subtle);
}

.rich-text-editor .jodit-container {
	border-radius: var(--bs-border-radius);
	/* Ne pas créer de conteneur de défilement : la barre d’outils doit rester
	   collée au haut du panneau ou de la modale qui défile. */
	overflow: visible;
}

.rich-text-editor .jodit-toolbar__box {
	position: sticky;
	top: 0;
	z-index: 12;
	background: var(--bs-body-bg);
}

.rich-text-editor .jodit-wysiwyg,
.rich-text-editor .tycms-rich-text-content {
	color: var(--bs-body-color);
	font-family: var(--bs-body-font-family);
	font-size: 16px;
	font-weight: 400;
	line-height: 1.5;
}

.tycms-rich-text-content p { margin: 0 0 1rem; }
.tycms-rich-text-content h1, .tycms-rich-text-content h2, .tycms-rich-text-content h3,
.tycms-rich-text-content h4, .tycms-rich-text-content h5, .tycms-rich-text-content h6 {
	margin: 1.25rem 0 .75rem;
	line-height: 1.25;
}
.tycms-rich-text-content blockquote {
	border-left: 3px solid var(--bs-border-color);
	margin: 1rem 0;
	padding-left: 1rem;
	color: var(--bs-secondary-color);
}
.tycms-rich-text-content pre {
	background: var(--bs-tertiary-bg);
	border-radius: var(--bs-border-radius);
	padding: .75rem;
	overflow: auto;
}
.tycms-rich-text-content img { max-width: 100%; height: auto; }
.tycms-rich-text-content img.float-none { float: none !important; }
.tycms-rich-text-content img.float-start { float: left !important; margin: 0 1rem 1rem 0; }
.tycms-rich-text-content img.float-end { float: right !important; margin: 0 0 1rem 1rem; }
.tycms-rich-text-content img.mx-auto { margin-left: auto !important; margin-right: auto !important; }
.tycms-rich-text-content img.d-block { display: block !important; }

.tycms-template-colors {
	display: grid;
	grid-template-columns: repeat(5, 1.75rem);
	gap: .35rem;
	max-width: 12rem;
	padding: .35rem;
}
.tycms-template-color {
	border: 1px solid var(--bs-border-color);
	border-radius: var(--bs-border-radius-sm);
	cursor: pointer;
	height: 1.75rem;
	width: 1.75rem;
}
.tycms-template-color:hover { outline: 2px solid var(--bs-primary); }

.rich-text-editor .jodit-toolbar-button .jodit-icon,
.rich-text-editor .jodit-toolbar-select .jodit-icon {
	height: 18px;
	width: 18px;
}
</style>
