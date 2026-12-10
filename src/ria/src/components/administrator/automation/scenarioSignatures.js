import { actionSignature } from './scenarioCompletions.js'

/**
 * Découpe une liste de paramètres en respectant les génériques et les valeurs
 * par défaut (`array<string>`, `["a", "b"]`).
 */
function splitTopLevel(text) {
	const parts = []
	let depth = 0
	let current = ''

	for (const char of text) {
		if (char === '(' || char === '[' || char === '{' || char === '<') depth++
		else if (char === ')' || char === ']' || char === '}' || char === '>') depth = Math.max(0, depth - 1)

		if (char === ',' && depth === 0) {
			parts.push(current)
			current = ''
			continue
		}

		current += char
	}

	if (current.trim() !== '') parts.push(current)

	return parts
}

/**
 * Extrait les paramètres d'une signature de fonction intégrée.
 *
 * Les fonctions du catalogue n'ont pas de métadonnées de paramètres ; leur
 * signature textuelle (`str::substr(string $value, int $start)`) suffit pour
 * l'affichage et la mise en évidence.
 */
function parseBuiltinParameters(signature) {
	const open = signature.indexOf('(')
	const close = signature.lastIndexOf(')')

	if (open === -1 || close <= open) return []

	const inner = signature.slice(open + 1, close).trim()

	if (inner === '') return []

	return splitTopLevel(inner).map((token) => {
		const trimmed = token.trim()
		const optional = trimmed.startsWith('?')
		const cleaned = optional ? trimmed.slice(1) : trimmed
		const match = /^(.+?)\s+\$(\w+)(?:\s*=\s*(.+))?$/.exec(cleaned)

		if (match === null) {
			return {
				name: cleaned,
				type: '',
				required: !optional,
				description: '',
				label: '',
			}
		}

		return {
			name: match[2],
			type: match[1].trim(),
			required: !optional && match[3] === undefined,
			description: '',
			label: '',
		}
	})
}

/**
 * Index des signatures utilisables par l'aide contextuelle.
 *
 * Les actions portent leurs paramètres et descriptions ; les fonctions
 * intégrées et les instructions sont décrites par leur signature.
 */
export function buildScenarioSignatures({
	builtins = [],
	actions = [],
	statements = [],
} = {}) {
	const signatures = new Map()

	for (const action of actions) {
		signatures.set(action.id, {
			id: action.id,
			signature: actionSignature(action),
			description: action.description ?? '',
			returnType: action.return_type ?? 'mixed',
			effect: action.effect ?? '',
			parameters: (action.parameters ?? []).map(parameter => ({
				name: parameter.name,
				type: parameter.type,
				required: parameter.required === true,
				description: parameter.description ?? '',
				label: parameter.label ?? '',
			})),
		})
	}

	for (const builtin of builtins) {
		signatures.set(builtin.id, {
			id: builtin.id,
			signature: builtin.signature ?? builtin.id,
			description: builtin.description ?? '',
			returnType: '',
			effect: builtin.effect ?? '',
			parameters: parseBuiltinParameters(builtin.signature ?? ''),
		})
	}

	for (const statement of statements) {
		signatures.set(statement.id, {
			id: statement.id,
			signature: statement.signature ?? statement.id,
			description: statement.description ?? '',
			returnType: '',
			effect: '',
			parameters: parseBuiltinParameters(statement.signature ?? ''),
		})
	}

	return signatures
}
