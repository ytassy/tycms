import { pagePreviewViewports } from './pagePreviewViewports.js'

export function visibleInLocale(node, locale) {
	// Une liste absente ou vide signifie « toutes les langues » ; une condition
	// mal formée reste masquée, comme dans le rendu PHP.
	const languages = node?.props?.common?.languages

	if (languages === undefined) return true
	if (!Array.isArray(languages)) return false

	return languages.length === 0 || languages.includes(locale)
}

// Le canevas conserve les nœuds masqués pour pouvoir les réafficher.
export function isNodeHidden(node) {
	return node?.props?.common?.visible === false
}

/**
 * Reproduit la classe Bootstrap `d-{taille}-none` : une taille masquée cache le
 * nœud à partir de ce format, pas seulement sur sa largeur exacte.
 */
export function hiddenAtViewport(node, viewport) {
	const hidden = node?.props?.common?.hidden_at
	if (!Array.isArray(hidden) || hidden.length === 0) return false

	const selected = pagePreviewViewports.findIndex(option => option.id === viewport)
	if (selected <= 0) return false

	return hidden.some(size => {
		const index = pagePreviewViewports.findIndex(option => option.id === size)
		return index > 0 && selected >= index
	})
}

/** Visibilité du canevas : conditions appliquées ou toutes les branches affichées. */
export function visibleInCanvas(node, locale, viewport, applyConditions = true) {
	if (!applyConditions) return true

	return !isNodeHidden(node) && visibleInLocale(node, locale) && !hiddenAtViewport(node, viewport)
}
