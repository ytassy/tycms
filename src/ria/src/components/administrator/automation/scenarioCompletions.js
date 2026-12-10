import { SCENARIO_KEYWORDS } from '../../common/scenarioKeywords.js'

const KEYWORD_DESCRIPTIONS = {
	if: 'Exécute un bloc lorsque la condition est vraie.',
	elseif: 'Ajoute une condition alternative à un if.',
	else: 'Bloc exécuté lorsque les conditions précédentes sont fausses.',
	foreach: 'Parcourt une liste ou une map.',
	for: 'Boucle avec initialisation, condition et incrément.',
	while: 'Boucle tant que la condition est vraie.',
	as: 'Nomme l’élément courant dans un foreach.',
	return: 'Retourne une valeur et termine la fonction.',
	break: 'Sort de la boucle courante.',
	continue: 'Passe à l’itération suivante.',
	function: 'Déclare une fonction ; main est le point d’entrée.',
	and: 'Et logique.',
	or: 'Ou logique.',
	not: 'Négation logique.',
	in: 'Teste l’appartenance.',
	stop: 'Arrête le scénario avec succès.',
	fail: 'Arrête le scénario en échec.',
	true: 'Booléen vrai.',
	false: 'Booléen faux.',
	null: 'Valeur absente.',
}

const TOKEN_BEFORE = /[$A-Za-z_][\w$]*(?:::(?:[A-Za-z_][\w$]*)?)?(?:\.(?:[\w$]+)?)*/

export function actionSignature(action) {
	const parameters = (action.parameters ?? []).map((parameter) => {
		const optional = parameter.required ? '' : '?'

		return `${parameter.name}${optional}: ${parameter.type}`
	})

	return `${action.id}(${parameters.join(', ')}): ${action.return_type ?? 'mixed'}`
}

function actionInfo(action) {
	const lines = [actionSignature(action)]

	if (action.description) lines.push('', action.description)
	if (action.effect) lines.push('', `Effet : ${String(action.effect).toUpperCase()}`)

	if (Array.isArray(action.parameters) && action.parameters.length > 0) {
		lines.push('', 'Paramètres :')

		for (const parameter of action.parameters) {
			const flags = [parameter.type, parameter.required ? 'requis' : 'facultatif']
			const label = parameter.label ? ` — ${parameter.label}` : ''

			lines.push(`- ${parameter.name} (${flags.join(', ')})${label} : ${parameter.description ?? ''}`)
		}
	}

	return lines.join('\n').trim()
}

function contextInfo(variable) {
	const lines = [variable.description ?? '']

	if (Array.isArray(variable.fields) && variable.fields.length > 0) {
		lines.push('', 'Champs :')

		for (const field of variable.fields) {
			const flags = [field.type, field.required ? 'requis' : 'facultatif']

			lines.push(`- ${field.name} (${flags.join(', ')}) : ${field.description ?? ''}`)
		}
	}

	return lines.join('\n').trim()
}

function addOption(options, option) {
	if (!options.has(option.label)) options.set(option.label, option)
}

/**
 * Construit les options d'autocomplétion à partir du catalogue serveur.
 *
 * La fonction reste pure : elle reçoit les listes déjà projetées par
 * `ScenarioEditor` et ne touche ni au DOM ni à CodeMirror. Les doublons de
 * libellé sont écartés, ce qui laisse `stop` et `fail` documentés par le
 * catalogue des instructions plutôt que par la liste des mots-clés.
 */
export function buildScenarioCompletionOptions({
	builtins = [],
	actions = [],
	statements = [],
	contextVariables = [],
} = {}) {
	const options = new Map()

	for (const builtin of builtins) {
		const detail = String(builtin.signature ?? '').slice(String(builtin.id).length).trim()

		addOption(options, {
			label: builtin.id,
			type: 'function',
			detail: detail || '()',
			info: `${builtin.signature ?? builtin.id}\n\n${builtin.description ?? ''}`.trim(),
			apply: `${builtin.id}(`,
		})
	}

	for (const action of actions) {
		addOption(options, {
			label: action.id,
			type: 'function',
			detail: `→ ${action.return_type ?? 'mixed'}`,
			info: actionInfo(action),
			apply: `${action.id}(`,
		})
	}

	for (const statement of statements) {
		addOption(options, {
			label: statement.id,
			type: 'keyword',
			detail: 'mot-clé',
			info: `${statement.signature ?? statement.id}\n\n${statement.description ?? ''}`.trim(),
		})
	}

	for (const variable of contextVariables) {
		addOption(options, {
			label: variable.name,
			type: 'variable',
			detail: variable.readonly ? 'lecture seule' : 'variable',
			info: contextInfo(variable),
		})

		for (const field of variable.fields ?? []) {
			addOption(options, {
				label: `${variable.name}.${field.name}`,
				type: 'property',
				detail: field.type,
				info: field.description ?? '',
			})
		}
	}

	for (const keyword of SCENARIO_KEYWORDS) {
		addOption(options, {
			label: keyword,
			type: 'keyword',
			detail: 'mot-clé',
			info: KEYWORD_DESCRIPTIONS[keyword] ?? '',
		})
	}

	return [...options.values()]
}

/**
 * Source CodeMirror : filtre le jeton courant et propose les options du
 * catalogue. `getOptions` est relu à chaque appel pour suivre le déclencheur
 * sélectionné sans recréer l'éditeur.
 */
export function createScenarioCompletionSource(getOptions) {
	return (context) => {
		const options = typeof getOptions === 'function' ? getOptions() : []

		if (!Array.isArray(options) || options.length === 0) return null

		const token = context.matchBefore(TOKEN_BEFORE)

		if (token === null) {
			if (!context.explicit) return null

			return { from: context.pos, options }
		}

		if (token.from === token.to && !context.explicit) return null

		return {
			from: token.from,
			options,
			validFor: /^[\w$:.]*$/,
		}
	}
}
