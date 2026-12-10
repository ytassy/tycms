import { reactive } from 'vue'

/**
 * État partagé de la progression affichée sur une page LMS.
 *
 * Les composants d'une même page (coches, barre de progression) lisent et
 * écrivent ce magasin : valider une leçon met à jour toutes les coches et la
 * barre sans rechargement. Un visiteur non connecté n'écrit rien en base : ses
 * coches restent dans le navigateur.
 */

const STORAGE_KEY = 'lms_lesson_progress'

export const progressState = reactive({
	// Statut par leçon : 1 = validée, 2 = validée puis modifiée.
	statuses: {},
	loggedIn: false,
	hydrated: false,
})

function readLocal() {
	try {
		const raw = window.localStorage.getItem(STORAGE_KEY)
		const parsed = raw === null ? {} : JSON.parse(raw)
		return parsed && typeof parsed === 'object' ? parsed : {}
	} catch {
		return {}
	}
}

function writeLocal(statuses) {
	try {
		window.localStorage.setItem(STORAGE_KEY, JSON.stringify(statuses))
	} catch {
		// Un stockage plein ou refusé laisse seulement la coche non mémorisée.
	}
}

/**
 * Charge l'état rendu par le serveur, une seule fois par page.
 *
 * Le serveur écrit les statuts connus dans un élément JSON : un seul point de
 * vérité, quel que soit l'ordre de montage des composants.
 */
export function hydrateProgress() {
	if (progressState.hydrated) return

	const element = document.getElementById('lms-lesson-state')
	let initial = {}

	try {
		initial = element === null ? {} : JSON.parse(element.textContent || '{}')
	} catch {
		initial = {}
	}

	progressState.loggedIn = initial.loggedIn === true
	progressState.statuses = progressState.loggedIn ? { ...(initial.statuses ?? {}) } : readLocal()
	progressState.hydrated = true
}

export function lessonStatus(lessonId) {
	return progressState.statuses[String(lessonId)] ?? null
}

export function isLessonValidated(lessonId) {
	const status = lessonStatus(lessonId)

	return status === 1 || status === 2
}

/**
 * Valide ou annule une leçon.
 *
 * Un compte écrit au serveur ; un visiteur non connecté coche dans son
 * navigateur. L'annulation retire la ligne serveur ou la clé locale : l'état
 * « non commencée » reste l'absence de statut.
 */
export async function setLessonStatus(api, lessonId, status) {
	const key = String(lessonId)
	const validated = status === 1

	if (!progressState.loggedIn) {
		if (validated) progressState.statuses[key] = 1
		else delete progressState.statuses[key]

		writeLocal(progressState.statuses)

		return { lessonId, status: validated ? 1 : 0, local: true }
	}

	const response = await api.post('/lms/api/lesson/progress', {
		lesson_id: lessonId,
		validated,
	})

	if (Number(response?.status) === 1) progressState.statuses[key] = 1
	else delete progressState.statuses[key]

	return response
}

/** Pourcentage validé parmi les leçons affichées. */
export function completedPercent(lessonIds) {
	if (!Array.isArray(lessonIds) || lessonIds.length === 0) return 0

	const done = lessonIds.filter((id) => isLessonValidated(id)).length

	return Math.round((done * 100) / lessonIds.length)
}

/** Au moins une leçon validée a-t-elle changé depuis ? */
export function hasUpdatedLessons() {
	return Object.values(progressState.statuses).includes(2)
}
