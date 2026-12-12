import { spacingLength } from './pageCommonStyle.js'

const sides = ['top', 'right', 'bottom', 'left']

const zero = value => !value || Number.parseFloat(value) === 0
const rawOrZero = value => zero(value) ? '0' : value
const negative = value => zero(value) ? '0' : `calc(-1 * ${value})`
const across = value => zero(value) ? '100%' : `calc(100% + ${value})`

const negatedSum = values => {
	const nonZero = values.map(rawOrZero).filter(value => value !== '0')
	if (nonZero.length === 0) return '0'
	return `calc(-1 * (${nonZero.join(' + ')}))`
}

const positiveSpacing = value => {
	if (value === null || value.startsWith('-') || Number.parseFloat(value) === 0) return null
	return value
}

const borderWidth = (style, side) => spacingLength(style[`border_${side}`], { positive: true }) ?? '0'
const marginValue = (style, side) => positiveSpacing(spacingLength(style[`margin_${side}`]))
const paddingValue = (style, side) => positiveSpacing(spacingLength(style[`padding_${side}`], { positive: true }))

/**
 * Construit les rectangles de l'overlay des espacements à partir des styles
 * communs. Les marges négatives, les pourcentages et les valeurs nulles ne
 * dessinent rien : la première version reste volontairement simple.
 */
export function spacingZones(style) {
	const source = style && typeof style === 'object' && !Array.isArray(style) ? style : {}
	const border = Object.fromEntries(sides.map(side => [side, borderWidth(source, side)]))
	const margin = Object.fromEntries(sides.map(side => [side, marginValue(source, side)]))
	const padding = Object.fromEntries(sides.map(side => [side, paddingValue(source, side)]))
	const zones = []

	// Les coins sont attribués aux bandes gauche/droite pour éviter de
	// superposer deux fonds translucides et de doubler l'opacité.
	if (margin.top) zones.push({ key: 'margin-top', kind: 'margin', style: {
		left: negative(border.left), right: negative(border.right),
		bottom: across(border.top), height: margin.top,
	} })
	if (margin.bottom) zones.push({ key: 'margin-bottom', kind: 'margin', style: {
		left: negative(border.left), right: negative(border.right),
		top: across(border.bottom), height: margin.bottom,
	} })
	if (margin.left) zones.push({ key: 'margin-left', kind: 'margin', style: {
		right: across(border.left), width: margin.left,
		top: negatedSum([border.top, margin.top]), bottom: negatedSum([border.bottom, margin.bottom]),
	} })
	if (margin.right) zones.push({ key: 'margin-right', kind: 'margin', style: {
		left: across(border.right), width: margin.right,
		top: negatedSum([border.top, margin.top]), bottom: negatedSum([border.bottom, margin.bottom]),
	} })

	if (padding.top) zones.push({ key: 'padding-top', kind: 'padding', style: {
		top: '0', left: rawOrZero(padding.left), right: rawOrZero(padding.right), height: padding.top,
	} })
	if (padding.bottom) zones.push({ key: 'padding-bottom', kind: 'padding', style: {
		bottom: '0', left: rawOrZero(padding.left), right: rawOrZero(padding.right), height: padding.bottom,
	} })
	if (padding.left) zones.push({ key: 'padding-left', kind: 'padding', style: {
		left: '0', top: '0', bottom: '0', width: padding.left,
	} })
	if (padding.right) zones.push({ key: 'padding-right', kind: 'padding', style: {
		right: '0', top: '0', bottom: '0', width: padding.right,
	} })

	return zones
}
