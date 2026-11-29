/**
 * Opérations pures sur la structure d'un formulaire.
 *
 * Ce module ne dépend ni de Vue ni de l'API : il construit des nœuds et
 * maintient l'invariant du bouton de soumission sur la dernière page.
 */
const clone = value => JSON.parse(JSON.stringify(value))

export function createPage() {
	return { id: crypto.randomUUID(), kind: 'page', title: '', sections: [createSection()] }
}

export function createSection() {
	return { id: crypto.randomUUID(), kind: 'section', title: '', show_title: false, elements: [] }
}

export function createElement(type) {
	const element = {
		id: crypto.randomUUID(),
		kind: type.kind,
		type: type.id,
		config: clone(type.default_config ?? {}),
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
}

/** Déplace le bouton de soumission vers la dernière section de la dernière page. */
export function moveSubmitToLastPage(content) {
	const lastPage = content.pages[content.pages.length - 1]
	if (!lastPage) return

	const lastSection = lastPage.sections[lastPage.sections.length - 1]
	if (!lastSection) return

	let submit = null

	for (const page of content.pages) {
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
}

/** Recrée un bouton si la structure n'en contient plus. */
export function ensureSubmit(content, submitType) {
	const exists = content.pages.some(page => page.sections.some(section =>
		section.elements.some(element => element.type === 'form.technical.submit')))

	if (exists) {
		moveSubmitToLastPage(content)
		return
	}

	const lastPage = content.pages[content.pages.length - 1]
	const lastSection = lastPage?.sections[lastPage.sections.length - 1]

	if (lastSection && submitType) lastSection.elements.push(createElement(submitType))
}

/**
 * Retrouve un nœud par identifiant, avec son emplacement.
 *
 * @returns {{type: 'page'|'section'|'element', node: object, pageIndex: number, sectionIndex?: number, elementIndex?: number}|null}
 */
export function findNode(content, nodeId) {
	for (const [pageIndex, page] of (content?.pages ?? []).entries()) {
		if (page.id === nodeId) return { type: 'page', node: page, pageIndex }

		for (const [sectionIndex, section] of (page.sections ?? []).entries()) {
			if (section.id === nodeId) return { type: 'section', node: section, pageIndex, sectionIndex }

			const elementIndex = (section.elements ?? []).findIndex(element => element.id === nodeId)
			if (elementIndex >= 0) {
				return { type: 'element', node: section.elements[elementIndex], pageIndex, sectionIndex, elementIndex }
			}
		}
	}

	return null
}
