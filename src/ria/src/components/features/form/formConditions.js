/**
 * Moteur de conditions côté Vue.
 *
 * Il applique exactement la sémantique du moteur PHP : arbre `all` / `any` /
 * `not`, opérateurs typés, première action gagnante et visibilité par ancêtre.
 * Les conditions lisent les réponses initiales, jamais les valeurs calculées.
 */

function isEmpty(value) {
	return value === null || value === '' || (Array.isArray(value) && value.length === 0)
}

function scalarEquals(left, right) {
	if (left === null || right === null) return left === right
	if (typeof left === 'number') return typeof right === 'number' && left === right
	if (typeof left === 'string') return typeof right === 'string' && left === right
	if (typeof left === 'boolean') return typeof right === 'boolean' && left === right
	return false
}

function compare(left, right) {
	if (typeof left === 'number' && typeof right === 'number') return left < right ? -1 : (left > right ? 1 : 0)
	if (typeof left === 'string' && typeof right === 'string') return left < right ? -1 : (left > right ? 1 : 0)
	return null
}

function isIn(answer, values) {
	if (answer === null || !Array.isArray(values) || values.length === 0) return false
	return values.some(candidate => scalarEquals(answer, candidate))
}

function textMatches(answer, needle, mode) {
	if (typeof answer !== 'string' || typeof needle !== 'string') return false
	if (mode === 'contains') return answer.includes(needle)
	if (mode === 'starts_with') return answer.startsWith(needle)
	if (mode === 'ends_with') return answer.endsWith(needle)
	return false
}

function listIntersects(answer, values) {
	if (!Array.isArray(answer) || !Array.isArray(values)) return false
	return values.some(candidate => answer.some(item => scalarEquals(item, candidate)))
}

function listContainsAll(answer, values) {
	if (!Array.isArray(answer) || !Array.isArray(values)) return false
	return values.every(candidate => answer.some(item => scalarEquals(item, candidate)))
}

export function evaluateCondition(condition, answers) {
	if (!condition || typeof condition !== 'object') return false

	if (Object.prototype.hasOwnProperty.call(condition, 'all')) {
		const children = condition.all
		if (!Array.isArray(children) || children.length === 0) return true
		return children.every(child => child && typeof child === 'object' && evaluateCondition(child, answers))
	}

	if (Object.prototype.hasOwnProperty.call(condition, 'any')) {
		const children = condition.any
		if (!Array.isArray(children) || children.length === 0) return false
		return children.some(child => child && typeof child === 'object' && evaluateCondition(child, answers))
	}

	if (Object.prototype.hasOwnProperty.call(condition, 'not')) {
		const child = condition.not
		return !child || typeof child !== 'object' || !evaluateCondition(child, answers)
	}

	const question = condition.question
	const operator = condition.operator
	if (typeof question !== 'string' || typeof operator !== 'string') return false

	const answer = answers[question] ?? null
	const value = condition.value ?? null
	const min = value && typeof value === 'object' && !Array.isArray(value) ? (value.min ?? null) : null
	const max = value && typeof value === 'object' && !Array.isArray(value) ? (value.max ?? null) : null

	switch (operator) {
		case 'eq': return scalarEquals(answer, value)
		case 'neq': return !scalarEquals(answer, value)
		case 'is_empty': return isEmpty(answer)
		case 'is_not_empty': return !isEmpty(answer)
		case 'lt': return compare(answer, value) === -1
		case 'lte': return [-1, 0].includes(compare(answer, value))
		case 'gt': return compare(answer, value) === 1
		case 'gte': return [0, 1].includes(compare(answer, value))
		case 'between': {
			if (min === null || max === null) return false
			const low = compare(answer, min)
			const high = compare(answer, max)
			return low !== null && low >= 0 && high !== null && high <= 0
		}
		case 'in': return isIn(answer, value)
		case 'not_in': return !isIn(answer, value)
		case 'contains': return textMatches(answer, value, 'contains')
		case 'not_contains': return !textMatches(answer, value, 'contains')
		case 'starts_with': return textMatches(answer, value, 'starts_with')
		case 'not_starts_with': return !textMatches(answer, value, 'starts_with')
		case 'ends_with': return textMatches(answer, value, 'ends_with')
		case 'not_ends_with': return !textMatches(answer, value, 'ends_with')
		case 'contains_any': return listIntersects(answer, value)
		case 'contains_all': return listContainsAll(answer, value)
		case 'excludes': return !listIntersects(answer, value)
		default: return false
	}
}

/**
 * Approximation des normalisations natives avant évaluation des conditions.
 *
 * PHP normalise chaque réponse via son handler avant de lire les conditions.
 * Cette fonction applique les mêmes règles simples pour garder des résultats
 * identiques sur les types natifs (trim, casse des codes, nombres, listes).
 */
export function normalizeAnswersForConditions(content, answers) {
	const normalized = { ...answers }

	for (const page of content?.pages ?? []) {
		for (const section of page.sections ?? []) {
			for (const question of section.elements ?? []) {
				if (question.kind !== 'question' || !(question.id in normalized)) continue
				const value = normalized[question.id]
				const type = question.type

				if (['form.question.text', 'form.question.textarea', 'form.question.email',
					'form.question.telephone', 'form.question.url'].includes(type)) {
					normalized[question.id] = typeof value === 'string' ? value.trim() : (value ?? null)
					continue
				}

				if (type === 'form.question.color') {
					normalized[question.id] = typeof value === 'string' ? value.trim().toLowerCase() : (value ?? null)
					continue
				}

				if (type === 'form.question.country') {
					normalized[question.id] = typeof value === 'string' ? value.trim().toUpperCase() : (value ?? null)
					continue
				}

				if (['form.question.number', 'form.question.rating', 'form.question.slider'].includes(type)) {
					if (value === null || value === '') {
						normalized[question.id] = null
					} else {
						const number = Number(value)
						normalized[question.id] = Number.isFinite(number) ? number : value
					}
					continue
				}

				if (type === 'form.question.checkbox') {
					normalized[question.id] = Array.isArray(value) ? value : []
					continue
				}

				if (type === 'form.question.legal') {
					normalized[question.id] = value === true
					continue
				}

				if (type === 'form.question.select' || type === 'form.question.radio'
					|| type === 'form.question.hidden' || type === 'form.question.datetime') {
					normalized[question.id] = value === null || value === '' ? null : value
				}
			}
		}
	}

	return normalized
}

/**
 * Exécute les règles et retourne la visibilité effective et les valeurs contrôlées.
 *
 * @param {object} content
 * @param {object} answers
 * @returns {{visibility: object, controlled: object, isVisible: Function, isControlled: Function, controlledValue: Function}}
 */
export function evaluateRules(content, inputAnswers) {
	const answers = normalizeAnswersForConditions(content, inputAnswers)
	const pages = new Set()
	const sections = new Map()
	const elements = new Map()

	for (const page of content?.pages ?? []) {
		if (!page || typeof page.id !== 'string') continue
		pages.add(page.id)

		for (const section of page.sections ?? []) {
			if (!section || typeof section.id !== 'string') continue
			sections.set(section.id, page.id)

			for (const element of section.elements ?? []) {
				if (element && typeof element.id === 'string') elements.set(element.id, section.id)
			}
		}
	}

	const decisions = {}
	const controlled = {}

	for (const rule of content?.rules ?? []) {
		if (!rule || rule.enabled !== true) continue
		if (!evaluateCondition(rule.when, answers)) continue

		for (const action of rule.then ?? []) {
			if (!action || typeof action.action !== 'string' || typeof action.target !== 'string') continue
			const target = action.target
			if (!pages.has(target) && !sections.has(target) && !elements.has(target)) continue

			if (action.action === 'show' || action.action === 'hide') {
				if (!Object.prototype.hasOwnProperty.call(decisions, target)) {
					decisions[target] = action.action === 'show'
				}
				continue
			}

			if (action.action === 'set_value' || action.action === 'copy_value') {
				if (Object.prototype.hasOwnProperty.call(controlled, target)) continue

				controlled[target] = action.action === 'set_value'
					? (action.value ?? null)
					: (answers[action.source] ?? null)
			}
		}
	}

	const visibility = {}
	for (const pageId of pages) visibility[pageId] = decisions[pageId] ?? true
	for (const [sectionId, pageId] of sections) {
		visibility[sectionId] = (decisions[sectionId] ?? true) && (visibility[pageId] ?? true)
	}
	for (const [elementId, sectionId] of elements) {
		visibility[elementId] = (decisions[elementId] ?? true) && (visibility[sectionId] ?? true)
	}

	return {
		visibility,
		controlled,
		isVisible: nodeId => visibility[nodeId] ?? true,
		isControlled: nodeId => Object.prototype.hasOwnProperty.call(controlled, nodeId),
		controlledValue: nodeId => controlled[nodeId] ?? null,
	}
}
