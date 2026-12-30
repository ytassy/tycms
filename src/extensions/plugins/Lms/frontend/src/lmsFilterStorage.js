const PREFIX = 'lms.filters.'

export function loadFilters(key, defaults) {
	try {
		const raw = window.localStorage.getItem(PREFIX + key)
		if (!raw) return { ...defaults }
		const value = JSON.parse(raw)
		return value && typeof value === 'object' ? { ...defaults, ...value } : { ...defaults }
	} catch {
		return { ...defaults }
	}
}

export function saveFilters(key, filters) {
	try {
		window.localStorage.setItem(PREFIX + key, JSON.stringify(filters))
	} catch {
		// Stockage indisponible ou plein : les filtres restent utilisables.
	}
}
