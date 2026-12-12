export const pageDisplayModesStorageKey = 'tycms.admin.pages.displayModes'

export const pageDisplayModeDefaults = Object.freeze({
	showOutlines: true,
	applyConditions: false,
	showSpacing: false,
})

function browserStorage() {
	try {
		return globalThis.localStorage ?? null
	} catch {
		// Un navigateur peut interdire l'accès au stockage local.
		return null
	}
}

/**
 * Relit les trois interrupteurs du canevas. Toute valeur absente, invalide ou
 * d'un autre type retombe sur le défaut, sans faire échouer l'éditeur.
 */
export function loadPageDisplayModes(storage = browserStorage()) {
	try {
		const saved = JSON.parse(storage?.getItem?.(pageDisplayModesStorageKey) ?? 'null')
		if (!saved || typeof saved !== 'object' || Array.isArray(saved)) {
			return { ...pageDisplayModeDefaults }
		}
		return {
			showOutlines: typeof saved.showOutlines === 'boolean' ? saved.showOutlines : pageDisplayModeDefaults.showOutlines,
			applyConditions: typeof saved.applyConditions === 'boolean' ? saved.applyConditions : pageDisplayModeDefaults.applyConditions,
			showSpacing: typeof saved.showSpacing === 'boolean' ? saved.showSpacing : pageDisplayModeDefaults.showSpacing,
		}
	} catch {
		return { ...pageDisplayModeDefaults }
	}
}

/** Ne conserve que les trois booléens ; une erreur de stockage reste silencieuse. */
export function savePageDisplayModes(modes, storage = browserStorage()) {
	const payload = {
		showOutlines: Boolean(modes?.showOutlines),
		applyConditions: Boolean(modes?.applyConditions),
		showSpacing: Boolean(modes?.showSpacing),
	}
	try {
		storage?.setItem?.(pageDisplayModesStorageKey, JSON.stringify(payload))
	} catch {
		// Le choix reste actif pour la session courante.
	}
}
