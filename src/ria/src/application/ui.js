import moment from 'moment'
import { useApplication } from './context.js'

/** Première lettre en majuscule ; null, vide ou undefined donnent une chaîne vide. */
export function ucFirst(text) {
	if (text === null || text === undefined || text === '') return ''
	const value = String(text)
	return value.charAt(0).toUpperCase() + value.slice(1)
}

/** Formatage d'affichage avec Moment ; null donne une chaîne vide. */
export function formatDate(date, format = 'dddd DD/MM/YYYY à HH:mm') {
	return date === null ? '' : moment(date).format(format)
}

/** Convertit une date UTC ou locale en date/heure du navigateur. */
export function utcToLocal(utcDateString, options = {}) {
	if (!utcDateString) return ''
	const normalized = utcDateString.endsWith('Z') || utcDateString.includes('+')
		? utcDateString
		: `${utcDateString.replace(' ', 'T')}Z`
	const date = new Date(normalized)
	if (Number.isNaN(date.getTime())) return utcDateString

	return new Intl.DateTimeFormat(navigator.language || 'fr-FR', {
		timeZone: Intl.DateTimeFormat().resolvedOptions().timeZone,
		year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
		...options,
	}).format(date)
}

/** Aides d'interface et contexte explicites pour les composants d'extension V1. */
export function createUi(application) {
	const store = () => {
		const definition = application.stores.useAppStore
		if (typeof definition !== 'function') {
			throw new Error('Le store d’interface du Core n’est pas encore enregistré.')
		}
		return application.bindStore(definition)
	}

	return {
		application,
		api: application.api,
		acl: application.acl,
		conf: application.conf,
		tools: application.tools,
		pubsub: application.pubsub,
		stores: application.stores,
		ucFirst,
		formatDate,
		utcToLocal,
		showModaleWait: (...args) => store().showModaleWait(...args),
		hideModaleWait: (...args) => store().hideModaleWait(...args),
		showModaleSuccess: (...args) => store().showModaleSuccess(...args),
		hideModaleSuccess: (...args) => store().hideModaleSuccess(...args),
		showModaleInfo: (...args) => store().showModaleInfo(...args),
		showModaleConfirm: (...args) => store().showModaleConfirm(...args),
		showModaleWarning: (...args) => store().showModaleWarning(...args),
		showModaleError: (...args) => store().showModaleError(...args),
		showModaleDanger: (...args) => store().showModaleDanger(...args),
		showModaleException: (...args) => store().showModaleException(...args),
		hideModaleMessage: (...args) => store().hideModaleMessage(...args),
		showModaleQuestionYesNo: (...args) => store().showModaleQuestionYesNo(...args),
		showModaleQuestion: (...args) => store().showModaleQuestion(...args),
		hideModaleQuestion: (...args) => store().hideModaleQuestion(...args),
		askInput: (...args) => store().askInput(...args),
		setNextApiUi: (...args) => store().setNextApiUi(...args),
		askYesNo: (text, callback) => store().showModaleQuestionYesNo(text, callback),
		askYesNoAsync: (text) => store().askYesNo(text),
		askYes: (text, callback) => store().showModaleQuestionYesNo(text, (answer) => {
			if (answer) callback(answer)
		}),
	}
}

/** Composable V1 : à appeler dans setup() ou un composant fournissant le contexte. */
export function useUi() {
	return createUi(useApplication())
}
