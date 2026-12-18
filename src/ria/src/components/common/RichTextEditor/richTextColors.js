import { templateColorName } from '../cssColorVariable.js'

// Palette native reprise de l’ancien éditeur pour conserver les repères visuels
// des utilisateurs et les couleurs déjà employées dans les contenus.
const nativeColors = [
	'#BFEDD2', '#FBEEB8', '#F8CAC6', '#ECCAFA', '#C2E0F4', '#2DC26B', '#F1C40F', '#E03E2D',
	'#B96AD9', '#3598DB', '#169179', '#E67E23', '#BA372A', '#843FA1', '#236FA1', '#ECF0F1',
	'#CED4D9', '#95A5A6', '#7E8C8D', '#34495E', '#000000', '#FFFFFF',
]

/**
 * Prépare la palette Jodit et les variables CSS de template.
 *
 * Les couleurs de template restent des références `var(--nom)` dans le contenu.
 * Jodit ne sait pas appliquer une valeur `var()` via sa commande de couleur
 * native : elles sont donc exposées séparément pour un sélecteur dédié.
 */
export function richTextColorPalette(catalogue, resolvedColors = []) {
	if (!Array.isArray(catalogue)) {
		return { templateEntries: [], nativeColors, variables: [], pickerColors: nativeColors }
	}

	const seen = new Set()
	const entries = catalogue.filter(entry => {
		if (!entry || typeof entry.variable !== 'string' || templateColorName(`var(${entry.variable})`) !== entry.variable
			|| typeof entry.label !== 'string' || !entry.label.trim() || seen.has(entry.variable)) return false
		seen.add(entry.variable)
		return true
	})
	if (!entries.length) {
		return { templateEntries: [], nativeColors, variables: [], pickerColors: nativeColors }
	}

	const variables = (Array.isArray(resolvedColors) ? resolvedColors : [])
		.filter(entry => entry && seen.has(entry.variable) && typeof entry.color === 'string'
			&& /^#[A-Fa-f0-9]{6}(?:[A-Fa-f0-9]{2})?$/.test(entry.color) && !/[\r\n]/.test(entry.color))
		.map(entry => ({ name: entry.variable, value: entry.color }))
	const previews = new Map(variables.map(entry => [entry.name, entry.value]))

	const templateEntries = entries.map(entry => ({
		value: `var(${entry.variable})`,
		label: `${entry.label} (template)`,
		// Le popup Jodit est monté hors du conteneur de l’éditeur : il ne peut pas
		// résoudre var(--nom) pour la pastille, mais la valeur appliquée reste la référence.
		preview: previews.get(entry.variable) ?? '#CED4D9',
	}))

	return {
		templateEntries,
		nativeColors,
		variables,
		// Le sélecteur natif Jodit affiche les groupes dans leur ordre de déclaration.
		pickerColors: {
			template: templateEntries.map(entry => entry.value),
			palette: nativeColors,
		},
	}
}
