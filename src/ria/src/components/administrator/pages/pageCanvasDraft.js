import { commonStyleIssues } from './pageCommonStyle.js'

/**
 * Prépare une copie du brouillon pour l'aperçu API.
 *
 * Le serveur valide tout le document avant de rendre un fragment. Pendant la
 * frappe, une valeur de style incomplète ne doit donc pas bloquer les autres
 * composants : on retire uniquement les champs que le canevas Vue ignore déjà.
 * Les conditions sont retirées de la copie quand le mode les ignore, et
 * `hidden_at` est toujours retiré car sa classe Bootstrap réagirait à la
 * largeur du navigateur, pas au format sélectionné dans l'éditeur.
 */
function canvasProps(props, options) {
	const common = props?.common
	if (!common || typeof common !== 'object' || Array.isArray(common)) return props

	let next = common

	// Conditions ignorées : le serveur doit rendre le nœud même masqué.
	if (!options.applyConditions && ('visible' in next || 'languages' in next)) {
		next = { ...next }
		delete next.visible
		delete next.languages
	}

	// Les tailles masquées sont évaluées côté Vue, pas par une media query dans l'iframe.
	if ('hidden_at' in next) {
		if (next === common) next = { ...next }
		delete next.hidden_at
	}

	const issues = commonStyleIssues(next)
	if (issues.length > 0) {
		if (next === common) next = { ...next }
		const style = next.style
		if (style && typeof style === 'object' && !Array.isArray(style)) {
			const clean = { ...style }
			for (const issue of issues) delete clean[issue.key]
			next.style = clean
		} else {
			delete next.style
		}
	}

	return next === common ? props : { ...props, common: next }
}

function canvasItems(items, options) {
	let changed = false
	const result = items.map(item => {
		const props = canvasProps(item?.props, options)
		let zones = item?.zones

		// Copier les zones seulement lorsqu'un de leurs corps change.
		if (zones && typeof zones === 'object') {
			let zonesChanged = false
			const nextZones = {}
			for (const [name, bodies] of Object.entries(zones)) {
				if (!Array.isArray(bodies)) { nextZones[name] = bodies; continue }
				let bodiesChanged = false
				const nextBodies = bodies.map(body => {
					const bodyProps = canvasProps(body?.props, options)
					const bodyItems = Array.isArray(body?.items) ? canvasItems(body.items, options) : body?.items
					if (bodyProps === body?.props && bodyItems === body?.items) return body
					bodiesChanged = true
					return { ...body, props: bodyProps, items: bodyItems }
				})
				if (bodiesChanged) zonesChanged = true
				nextZones[name] = bodiesChanged ? nextBodies : bodies
			}
			if (zonesChanged) { zones = nextZones; changed = true }
		}

		if (props === item?.props && zones === item?.zones) return item
		changed = true
		return { ...item, props, zones }
	})

	return changed ? result : items
}

export function canvasDraft(document, { applyConditions = true } = {}) {
	if (!document || typeof document !== 'object' || !Array.isArray(document.items)) return document

	const items = canvasItems(document.items, { applyConditions })

	return items === document.items ? document : { ...document, items }
}
