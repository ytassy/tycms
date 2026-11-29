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
