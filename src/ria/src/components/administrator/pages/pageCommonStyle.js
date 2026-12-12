import { isPageColor, hasVisibleTint } from '../../common/pageColors.js'

const sides = ['top', 'right', 'bottom', 'left']
const length = /^(?:0|-?(?:0|[1-9][0-9]{0,3})(?:px|rem|em|%))$/
const positiveLength = /^(?:0|(?:0|[1-9][0-9]{0,3})(?:px|rem|em|%))$/
const image = /^\/(?!\/)[a-zA-Z0-9_./%~-]+$/
const positions = ['static', 'relative', 'absolute', 'sticky']
const textAlignments = ['left', 'center', 'right']
const borderStyles = ['solid', 'dashed', 'dotted', 'double']
const backgroundPositions = ['center', 'top', 'bottom', 'left', 'right']
const backgroundSizes = ['auto', 'cover', 'contain']
const percent = /^(?:100|[1-9]?[0-9])$/
const backgroundPercentPosition = /^((?:100|[1-9]?[0-9]))% ((?:100|[1-9]?[0-9]))%$/

export const styleSides = sides.map(id => ({ id, label: { top: 'Haut', right: 'Droite', bottom: 'Bas', left: 'Gauche' }[id] }))

const sideNames = { top: 'haute', right: 'droite', bottom: 'basse', left: 'gauche' }
const fixedStyleLabels = {
	border_style: 'Type de bordure', border_color: 'Couleur de bordure', border_radius: 'Rayon des angles',
	color: 'Couleur du texte', link_color: 'Couleur des liens', background_color: 'Couleur de fond',
	background_image: 'Image de fond', background_position: 'Placement de l’image', background_size: 'Taille de l’image',
	background_image_opacity: 'Opacité de l’image de fond', background_image_tint: 'Filigrane',
	text_align: 'Alignement du texte', position: 'Position',
}
const lengthHint = 'Saisissez 0 ou une longueur en px, rem, em ou %.'
const positiveLengthHint = 'Saisissez 0 ou une longueur positive en px, rem, em ou %.'
const colorHint = 'Choisissez un code hexadécimal ou une couleur de la template.'
const choiceHint = 'Choisissez une valeur proposée.'

/**
 * Longueur exploitable hors du compilateur de styles, par exemple pour
 * l'overlay des marges. Les pourcentages sont exclus par défaut : ils se
 * calculent sur la largeur du parent, pas sur le nœud lui-même.
 */
export function spacingLength(value, { positive = false, allowPercent = false } = {}) {
	if (typeof value !== 'string' || value === '') return null
	if (!(positive ? positiveLength : length).test(value)) return null
	if (!allowPercent && value.endsWith('%')) return null
	return value
}

/**
 * Mêmes champs et mêmes règles que PageCommonStyles::validate.
 * L'aperçu s'en sert pour signaler une saisie incomplète sans appeler le serveur.
 */
function styleRule(key) {
	const side = /^(margin|padding|border|offset)_(top|right|bottom|left)$/.exec(key)?.[2]
	if (side) {
		const prefix = key.slice(0, key.indexOf('_'))
		return {
			test: value => (prefix === 'margin' || prefix === 'offset' ? length : positiveLength).test(value),
			message: prefix === 'margin' || prefix === 'offset' ? lengthHint : positiveLengthHint,
		}
	}
	switch (key) {
		case 'border_radius': return { test: value => positiveLength.test(value), message: positiveLengthHint }
		case 'border_color': case 'color': case 'link_color': case 'background_color':
			return { test: value => isPageColor(value), message: colorHint }
		case 'background_image_tint': return { test: value => isPageColor(value, false), message: colorHint }
		case 'background_image':
			return { test: value => image.test(value) && !value.includes('..'), message: 'Choisissez un chemin local commençant par /, sans « .. ».' }
		case 'background_image_opacity': return { test: value => percent.test(value), message: 'Choisissez un entier de 0 à 100.' }
		case 'background_position':
			return { test: value => backgroundPositions.includes(value) || backgroundPercentPosition.test(value), message: choiceHint }
		case 'background_size': return { test: value => backgroundSizes.includes(value), message: choiceHint }
		case 'border_style': return { test: value => borderStyles.includes(value), message: choiceHint }
		case 'text_align': return { test: value => textAlignments.includes(value), message: choiceHint }
		case 'position': return { test: value => positions.includes(value), message: choiceHint }
		default: return null
	}
}

export function styleFieldLabel(key) {
	if (fixedStyleLabels[key]) return fixedStyleLabels[key]
	const match = /^(margin|padding|border|offset)_(top|right|bottom|left)$/.exec(key)
	if (!match) return key
	const prefix = { margin: 'Marge', padding: 'Marge intérieure', border: 'Bordure', offset: 'Décalage' }[match[1]]
	return `${prefix} ${sideNames[match[2]]}`
}

/** Retourne les champs de style refusés par le serveur, avec un message lisible. */
export function commonStyleIssues(common) {
	const style = common?.style
	if (style === undefined || style === null) return []
	if (typeof style !== 'object' || Array.isArray(style)) {
		return [{ key: 'style', label: 'Styles', message: 'La valeur des styles doit être un objet.' }]
	}
	const issues = []
	for (const [key, value] of Object.entries(style)) {
		const rule = styleRule(key)
		if (!rule) {
			issues.push({ key, label: styleFieldLabel(key), message: 'Ce champ de style n’est pas reconnu.' })
			continue
		}
		// Le serveur accepte une chaîne vide ; les contrôles ne portent que sur les valeurs renseignées.
		if (typeof value === 'string' && value === '') continue
		if (typeof value !== 'string' || !rule.test(value)) {
			issues.push({ key, label: styleFieldLabel(key), message: rule.message })
		}
	}
	return issues
}

export function backgroundPositionAxes(value) {
	const match = typeof value === 'string' ? backgroundPercentPosition.exec(value) : null
	return match ? { x: Number(match[1]), y: Number(match[2]) } : null
}

export function hasLayeredBackground(common) {
	const source = common?.style ?? {}
	if (typeof source.background_image !== 'string' || !image.test(source.background_image) || source.background_image.includes('..')) return false
	const imageOpacity = typeof source.background_image_opacity === 'string' && percent.test(source.background_image_opacity)
		? Number(source.background_image_opacity) : 100
	const tint = source.background_image_tint
	return imageOpacity < 100 || hasVisibleTint(tint)
}

export function hasLinkColor(common) {
	return isPageColor(common?.style?.link_color)
}

/** Apply only values accepted by the PHP style compiler to the live canvas. */
export function canvasStyle(common) {
	const source = common?.style ?? {}
	const result = {}
	const hasBorderWidth = sides.some(side => typeof source[`border_${side}`] === 'string' && positiveLength.test(source[`border_${side}`]))
	if (hasBorderWidth) result.borderWidth = '0'
	for (const side of sides) {
		for (const [prefix, rule] of [['margin', length], ['padding', positiveLength], ['border', positiveLength]]) {
			const value = source[`${prefix}_${side}`]
			if (typeof value === 'string' && rule.test(value)) result[`${prefix}${side[0].toUpperCase()}${side.slice(1)}${prefix === 'border' ? 'Width' : ''}`] = value
		}
		const offset = source[`offset_${side}`]
		if (typeof offset === 'string' && length.test(offset)) result[side] = offset
	}
	if (hasBorderWidth) result.borderStyle = borderStyles.includes(source.border_style) ? source.border_style : 'solid'
	if (borderStyles.includes(source.border_style)) result.borderStyle = source.border_style
	if (isPageColor(source.border_color)) result.borderColor = source.border_color
	if (typeof source.border_radius === 'string' && positiveLength.test(source.border_radius)) result.borderRadius = source.border_radius
	for (const [field, cssField] of [['color', 'color'], ['background_color', 'backgroundColor']]) {
		if (isPageColor(source[field])) result[cssField] = source[field]
	}
	// La variable est héritée ; un composant enfant peut définir sa propre couleur.
	if (hasLinkColor(common)) result['--page-link-color'] = source.link_color
	if (textAlignments.includes(source.text_align)) result.textAlign = source.text_align
	if (typeof source.background_image === 'string' && image.test(source.background_image) && !source.background_image.includes('..')) {
		const position = backgroundPositions.includes(source.background_position) || backgroundPositionAxes(source.background_position)
			? source.background_position : null
		if (hasLayeredBackground(common)) {
			result.isolation = 'isolate'
			result['--page-background-image'] = `url("${source.background_image}")`
			result['--page-background-opacity'] = String(
				typeof source.background_image_opacity === 'string' && percent.test(source.background_image_opacity)
					? Number(source.background_image_opacity) / 100 : 1)
			result['--page-background-position'] = position ?? '0% 0%'
			result['--page-background-size'] = backgroundSizes.includes(source.background_size) ? source.background_size : 'auto'
			result['--page-background-tint-color'] = isPageColor(source.background_image_tint, false)
				? source.background_image_tint : 'transparent'
		} else {
			result.backgroundImage = `url("${source.background_image}")`
			result.backgroundRepeat = 'no-repeat'
			if (position) result.backgroundPosition = position
			if (backgroundSizes.includes(source.background_size)) result.backgroundSize = source.background_size
		}
	}
	if (positions.includes(source.position)) result.position = source.position
	if (hasLayeredBackground(common) && (!result.position || result.position === 'static')) result.position = 'relative'
	return result
}
