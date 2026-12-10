import { selectLocalizedText } from '../../../common/localizedText.js'

const NUMBER_TYPES = ['form.question.number', 'form.question.rating', 'form.question.slider']
const TEXT_TYPES = [
	'form.question.text', 'form.question.textarea', 'form.question.email',
	'form.question.telephone', 'form.question.url', 'form.question.color',
	'form.question.country', 'form.question.rich_text',
]

const OPERATOR_LABELS = {
	eq: 'est égal à',
	neq: 'est différent de',
	is_empty: 'est vide',
	is_not_empty: 'n’est pas vide',
	lt: 'est inférieur à',
	lte: 'est inférieur ou égal à',
	gt: 'est supérieur à',
	gte: 'est supérieur ou égal à',
	between: 'est compris entre',
	in: 'fait partie de',
	not_in: 'ne fait pas partie de',
	contains: 'contient',
	not_contains: 'ne contient pas',
	starts_with: 'commence par',
	not_starts_with: 'ne commence pas par',
	ends_with: 'se termine par',
	not_ends_with: 'ne se termine pas par',
	contains_any: 'contient au moins un de',
	contains_all: 'contient tous',
	excludes: 'ne contient aucun de',
}

const ERROR_MESSAGES = {
	unknown_operator: 'Opérateur inconnu.',
	unknown_question: 'Question introuvable.',
	unknown_target: 'Cible introuvable.',
	unknown_source: 'Question source introuvable.',
	unexpected_property: 'Propriété inconnue.',
	value_required: 'Valeur obligatoire.',
	invalid_condition: 'Condition incomplète.',
	condition_too_deep: 'Condition trop imbriquée.',
	too_many_conditions: 'Trop de conditions.',
	too_many_actions: 'Trop d’actions.',
	invalid_action_target: 'La cible doit être une question.',
	hidden_value_not_controllable: 'Un champ caché fixe ou de contexte ne peut pas être calculé.',
	incompatible_copy: 'Les types de la source et de la cible sont incompatibles.',
	invalid_action_value: 'Valeur incompatible avec la question cible.',
	forbidden_dependency: 'Une condition lit une question contrôlée ou masquable.',
	duplicate_id: 'Identifiant dupliqué.',
}

export function localize(value, locale) {
	return selectLocalizedText(value, locale)
}

export function questionLabel(question, locale) {
	const label = localize(question?.label, locale)
	if (label) return label
	return question?.technical_name || question?.id || 'Question'
}

export function collectQuestions(content) {
	const questions = []

	for (const page of content?.pages ?? []) {
		for (const section of page.sections ?? []) {
			for (const element of section.elements ?? []) {
				if (element.kind === 'question') questions.push(element)
			}
		}
	}

	return questions
}

export function collectReadableQuestions(content) {
	return collectQuestions(content).filter(question => question.type !== 'form.question.hidden')
}

export function collectControllableTargets(content) {
	return collectQuestions(content).filter(question =>
		question.type !== 'form.question.hidden' || question.config?.source === 'controlled')
}

export function collectTargets(content, locale) {
	const targets = []
	let pageIndex = 0

	for (const page of content?.pages ?? []) {
		pageIndex += 1
		const pageTitle = localize(page.title, locale)
		targets.push({ id: page.id, kind: 'page', label: `Page ${pageIndex}${pageTitle ? ` — ${pageTitle}` : ''}` })
		let sectionIndex = 0

		for (const section of page.sections ?? []) {
			sectionIndex += 1
			const sectionTitle = localize(section.title, locale)
			targets.push({
				id: section.id,
				kind: 'section',
				label: `Section ${sectionIndex}${sectionTitle ? ` — ${sectionTitle}` : ''}`,
			})

			for (const element of section.elements ?? []) {
				const label = element.kind === 'question'
					? questionLabel(element, locale)
					: (localize(element.content, locale) || element.type)
				targets.push({ id: element.id, kind: 'element', label: `${label} (${element.type})` })
			}
		}
	}

	return targets
}

export function staticOptions(question, locale) {
	const source = question?.config?.options_source
	if (source?.mode !== 'static' || !Array.isArray(source.options)) return []
	return source.options.map(option => ({
		value: option.value,
		label: localize(option.label, locale) || option.value,
		disabled: option.disabled === true,
	}))
}

export function valueModeForQuestion(question) {
	if (question?.type === 'form.question.checkbox') return 'list'
	if (question?.type === 'form.question.legal') return 'boolean'
	if (NUMBER_TYPES.includes(question?.type)) return 'number'
	if (['form.question.select', 'form.question.radio'].includes(question?.type)) return 'options'
	return 'text'
}

export function defaultValueForQuestion(question) {
	const mode = valueModeForQuestion(question)
	if (mode === 'list') return []
	if (mode === 'boolean') return false
	if (mode === 'number') return null
	return ''
}

export function operatorOptions(question) {
	const type = question?.type
	const operators = type === 'form.question.checkbox'
		? ['is_empty', 'is_not_empty']
		: ['eq', 'neq', 'is_empty', 'is_not_empty']

	if (NUMBER_TYPES.includes(type) || type === 'form.question.datetime') {
		operators.push('lt', 'lte', 'gt', 'gte', 'between')
	}

	if (TEXT_TYPES.includes(type)) {
		operators.push('contains', 'not_contains', 'starts_with', 'not_starts_with', 'ends_with', 'not_ends_with')
	}

	if (type === 'form.question.checkbox') {
		operators.push('contains_any', 'contains_all', 'excludes')
	} else if (type !== 'form.question.legal') {
		operators.push('in', 'not_in')
	}

	return operators.map(value => ({ value, label: OPERATOR_LABELS[value] ?? value }))
}

export function operatorLabel(operator) {
	return OPERATOR_LABELS[operator] ?? operator
}

export function operatorNeedsValue(operator) {
	return operator !== 'is_empty' && operator !== 'is_not_empty'
}

export function isBetweenOperator(operator) {
	return operator === 'between'
}

export function isListOperator(operator) {
	return ['in', 'not_in', 'contains_any', 'contains_all', 'excludes'].includes(operator)
}

export function isNumericQuestion(question) {
	return NUMBER_TYPES.includes(question?.type)
}

export function parseScalar(raw, question) {
	if (isNumericQuestion(question)) {
		const value = Number(raw)
		return Number.isFinite(value) ? value : null
	}

	if (question?.type === 'form.question.legal') return raw === true
	return raw
}

export function parseList(raw, question) {
	if (Array.isArray(raw)) return raw

	const values = String(raw ?? '')
		.split(',')
		.map(value => value.trim())
		.filter(value => value !== '')

	return isNumericQuestion(question) ? values.map(Number).filter(Number.isFinite) : values
}

export function conditionErrorMessage(code) {
	return ERROR_MESSAGES[code] ?? code
}
