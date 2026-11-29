/**
 * Registres Vue propres aux formulaires utilisateur.
 *
 * Ils sont distincts du registre des formulaires techniques : un type de
 * question utilisateur ne doit jamais être enregistré par
 * `registerFormFieldComponent`. Les composants sont désignés par identifiant
 * logique, jamais par un chemin d'import fourni par le serveur.
 */
const questionComponents = new Map()
const runtimeComponents = new Map()

const SLOTS = ['editor', 'input', 'readonly']

export function registerUserFormQuestionComponents(typeId, components) {
	if (typeof typeId !== 'string' || !/^[a-z][a-z0-9_-]*(\.[a-z][a-z0-9_-]*)+$/.test(typeId)) {
		throw new Error(`Identifiant de type de question invalide : ${typeId}`)
	}
	if (!components || typeof components !== 'object' || Array.isArray(components)) {
		throw new Error(`Composants invalides pour le type ${typeId}`)
	}

	const entry = {}
	for (const slot of SLOTS) {
		if (components[slot]) entry[slot] = components[slot]
	}
	if (!entry.input) throw new Error(`Composant input obligatoire pour le type ${typeId}`)
	if (questionComponents.has(typeId)) throw new Error(`Type de question déjà enregistré : ${typeId}`)

	questionComponents.set(typeId, entry)
}

export function resolveUserFormQuestionComponent(typeId, slot = 'input') {
	if (!SLOTS.includes(slot)) {
		throw new Error(`Emplacement de composant inconnu : ${slot}`)
	}

	return questionComponents.get(typeId)?.[slot] ?? null
}

export function registerUserFormRuntimeComponent(name, component) {
	if (typeof name !== 'string' || !/^[a-z][a-z0-9-]{0,63}$/.test(name)) {
		throw new Error(`Identifiant de composant de runtime invalide : ${name}`)
	}
	if (!component) throw new Error(`Composant de runtime manquant : ${name}`)
	if (runtimeComponents.has(name)) throw new Error(`Composant de runtime déjà enregistré : ${name}`)

	runtimeComponents.set(name, component)
}

export function resolveUserFormRuntimeComponent(name) {
	return runtimeComponents.get(name) ?? null
}
