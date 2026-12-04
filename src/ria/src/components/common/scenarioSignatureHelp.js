import { StateField } from '@codemirror/state'
import { showTooltip } from '@codemirror/view'
import { findScenarioCall } from './scenarioCallContext.js'

function parameterLabel(parameter) {
	const optional = parameter.required ? '' : '?'
	const type = parameter.type ? `: ${parameter.type}` : ''

	return `${parameter.name}${optional}${type}`
}

function buildSignatureDom(current) {
	const dom = document.createElement('div')
	dom.className = 'cm-signature-help'

	const title = document.createElement('div')
	title.className = 'cm-signature-help-title'
	title.textContent = current.entry.signature
	dom.appendChild(title)

	if (current.entry.parameters.length > 0) {
		const parameters = document.createElement('div')
		parameters.className = 'cm-signature-help-params'

		current.entry.parameters.forEach((parameter, index) => {
			const item = document.createElement('span')
			item.className = index === current.argumentIndex
				? 'cm-signature-help-param current'
				: 'cm-signature-help-param'
			item.textContent = parameterLabel(parameter)
			parameters.appendChild(item)
		})

		dom.appendChild(parameters)
	}

	const parameter = current.entry.parameters[current.argumentIndex] ?? null
	let description = parameter
		? [parameter.label, parameter.description].filter(Boolean).join(' — ')
		: ''

	// Une fonction intégrée n'a pas de description par paramètre : on retombe
	// sur la documentation générale de la fonction.
	if (!description) description = current.entry.description ?? ''

	if (description) {
		const doc = document.createElement('div')
		doc.className = 'cm-signature-help-doc'
		doc.textContent = description
		dom.appendChild(doc)
	}

	return dom
}

function locateCall(state, getSignatures) {
	const signatures = typeof getSignatures === 'function' ? getSignatures() : null

	if (!(signatures instanceof Map) || signatures.size === 0) return null

	const selection = state.selection.main

	// Une sélection masque l'aide : le curseur n'est plus un point d'insertion.
	if (!selection.empty) return null

	const call = findScenarioCall(state.doc.toString(), selection.head)

	if (call === null) return null

	const entry = signatures.get(call.id)

	if (entry === undefined) return null

	return { ...call, entry }
}

/**
 * Aide à la signature du langage de scénarios.
 *
 * Le champ recalcule l'appel courant à chaque transaction. Le tooltip reste
 * affiché tant que le curseur est dans un appel connu et met en évidence le
 * paramètre en cours ; il ne remplace pas la validation serveur.
 */
export function createScenarioSignatureHelp(getSignatures) {
	const field = StateField.define({
		create: state => locateCall(state, getSignatures),
		update: (_value, transaction) => locateCall(transaction.state, getSignatures),
		provide: value => showTooltip.from(value, current => (
			current === null
				? null
				: {
					pos: current.open,
					above: true,
					create: () => ({ dom: buildSignatureDom(current) }),
				}
		)),
	})

	return [field]
}
