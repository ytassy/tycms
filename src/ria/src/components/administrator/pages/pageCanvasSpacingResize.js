const directions = {
	margin: { top: -1, bottom: 1, left: -1, right: 1 },
	padding: { top: 1, bottom: -1, left: 1, right: -1 },
}

/**
 * Convertit le déplacement du pointeur en valeur d'espacement.
 * Les marges et paddings restent positifs ; le pas vaut 1 px ou 10 px avec Maj.
 */
export function spacingValueFromDrag({ kind, side, startValue, dx, dy, step = 1 }) {
	const sign = directions[kind]?.[side]
	if (!sign) return 0

	const distance = side === 'top' || side === 'bottom' ? dy : dx
	const raw = Math.max(0, Number(startValue) + sign * Number(distance))
	const increment = step === 10 ? 10 : 1
	const rounded = Math.round(raw / increment) * increment

	return Math.min(9999, Math.max(0, rounded))
}

export function spacingHandleLabel(kind, side) {
	const kinds = { margin: 'Marge', padding: 'Padding' }
	const sides = { top: 'haute', right: 'droite', bottom: 'basse', left: 'gauche' }
	return `${kinds[kind] ?? 'Espacement'} ${sides[side] ?? side} : glisser pour ajuster`
}
