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
		ui: {},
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
		// Nom stable pour l'automatisation ; l'auteur peut le renommer.
		element.technical_name = 'question_' + crypto.randomUUID().replace(/-/g, '').slice(0, 8)
	}

	return element
}

/** Retrouve le premier élément d'un type donné, avec sa section. */
function findElementByType(content, type) {
	for (const page of content?.pages ?? []) {
		for (const section of page.sections ?? []) {
			const element = (section.elements ?? []).find(candidate => candidate.type === type)
			if (element) return { page, section, element }
		}
	}

	return null
}

/**
 * Garantit que le captcha est placé avec le bouton de soumission.
 *
 * Le validateur exige que le captcha et le bouton partagent la même section,
 * et le captcha doit précéder le bouton. Un captcha isolé dans une autre
 * section est déplacé avant le bouton ; un captcha placé après lui est remonté.
 * Un doublon éventuel reste en place pour que l'auteur puisse le supprimer.
 *
 * @returns {boolean} vrai si le contenu a été modifié
 */
export function ensureCaptchaWithSubmit(content) {
	const submit = findElementByType(content, 'form.technical.submit')
	if (!submit) return false

	const captcha = findElementByType(content, 'form.technical.captcha')
	if (!captcha) return false

	const submitIndex = submit.section.elements.indexOf(submit.element)

	if (captcha.section === submit.section) {
		const captchaIndex = submit.section.elements.indexOf(captcha.element)
		if (captchaIndex < submitIndex) return false
		submit.section.elements.splice(captchaIndex, 1)
		submit.section.elements.splice(submitIndex, 0, captcha.element)
		return true
	}

	captcha.section.elements.splice(captcha.section.elements.indexOf(captcha.element), 1)
	submit.section.elements.splice(submitIndex, 0, captcha.element)
	return true
}

/**
 * Donne un nom technique stable aux questions qui n'en ont pas.
 *
 * Les brouillons antérieurs à l'introduction du nom technique n'en possèdent
 * pas, alors que la publication l'exige. Le nom dérive de l'identifiant de
 * l'élément pour rester stable d'un chargement à l'autre.
 *
 * @returns {boolean} vrai si le contenu a été modifié
 */
export function ensureQuestionTechnicalNames(content) {
	const used = new Set()
	const questions = []

	for (const page of content?.pages ?? []) {
		for (const section of page.sections ?? []) {
			for (const element of section.elements ?? []) {
				if (element.kind !== 'question') continue
				if (element.technical_name) used.add(element.technical_name)
				questions.push(element)
			}
		}
	}

	let changed = false

	for (const element of questions) {
		if (element.technical_name != null) continue

		const base = 'question_' + String(element.id ?? '').replace(/-/g, '').slice(0, 8)
		let name = base === 'question_' ? 'question' : base
		let suffix = 2
		while (used.has(name)) name = `${base}_${suffix++}`
		used.add(name)
		element.technical_name = name
		changed = true
	}

	return changed
}

/**
 * Sections aplaties dans l'ordre de lecture, avec leur page.
 *
 * @param {object} content
 * @returns {Array<{page: object, pageIndex: number, section: object, sectionIndex: number}>}
 */
function flatSections(content) {
	const result = []

	for (const [pageIndex, page] of (content?.pages ?? []).entries()) {
		for (const [sectionIndex, section] of (page.sections ?? []).entries()) {
			result.push({ page, pageIndex, section, sectionIndex })
		}
	}

	return result
}

/** Retrouve une section et ses index dans le contenu. */
export function findSectionLocation(content, section) {
	return flatSections(content).find(entry => entry.section === section) ?? null
}

/**
 * Calcule la destination d'un déplacement d'élément.
 *
 * À l'intérieur d'une section, le déplacement garde le comportement habituel.
 * En haut de la première position, l'élément rejoint la fin de la section
 * précédente ; en bas de la dernière, il rejoint le début de la suivante.
 * La traversée d'une page à l'autre suit l'ordre de lecture.
 *
 * @returns {{section: object, index: number}|null}
 */
export function findElementMoveTarget(content, section, index, delta) {
	const entries = flatSections(content)
	const currentIndex = entries.findIndex(entry => entry.section === section)

	if (currentIndex < 0) return null

	const elements = section.elements ?? []
	const targetIndex = index + delta

	if (targetIndex >= 0 && targetIndex < elements.length) {
		return { section, index: targetIndex }
	}

	const adjacent = entries[currentIndex + delta]

	if (!adjacent) return null

	const adjacentElements = adjacent.section.elements ?? []

	return {
		section: adjacent.section,
		index: delta < 0 ? adjacentElements.length : 0,
	}
}

/** Indique si une flèche a une destination. */
export function canMoveElement(content, section, index, delta) {
	return findElementMoveTarget(content, section, index, delta) !== null
}

/**
 * Déplace un élément dans sa section ou vers une section voisine.
 *
 * @returns {{section: object, index: number}|null} Nouvelle position, ou null.
 */
export function moveElementAcrossSections(content, section, index, delta) {
	const target = findElementMoveTarget(content, section, index, delta)

	if (!target) return null

	const [element] = section.elements.splice(index, 1)
	const insertIndex = Math.min(target.index, target.section.elements.length)

	target.section.elements.splice(insertIndex, 0, element)

	return { section: target.section, index: insertIndex }
}

/**
 * Section d'accueil du captcha : la section demandée sur la dernière page,
 * sinon la dernière section de la dernière page pour conserver l'invariant.
 *
 * @returns {{page: object, pageIndex: number, section: object, sectionIndex: number, moved: boolean}|null}
 */
export function captchaPlacement(content, section) {
	const location = findSectionLocation(content, section)
	if (!location) return null

	const lastPageIndex = (content.pages ?? []).length - 1
	if (location.pageIndex === lastPageIndex) return { ...location, moved: false }

	const lastPage = content.pages[lastPageIndex]
	const lastSection = lastPage?.sections?.[lastPage.sections.length - 1]
	const destination = findSectionLocation(content, lastSection)

	return destination ? { ...destination, moved: true } : null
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
			if (section === lastSection) {
				ensureCaptchaWithSubmit(content)
				return
			}
			submit = section.elements.splice(index, 1)[0]
			break
		}
		if (submit) break
	}

	if (submit) lastSection.elements.push(submit)
	ensureCaptchaWithSubmit(content)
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
