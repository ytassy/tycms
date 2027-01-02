import { inject } from 'vue'
import { createPinia } from 'pinia'
import Api from './api.js'
import Acl from './acl.js'
import { PubSub } from './pubsub.js'
import { initAndGetTools } from './tools.js'

export const applicationKey = Symbol('application')

export function createApplicationContext(globalConfiguration = {}) {
	const application = {}

	// Une page = un contexte applicatif. La Pinia est portée par le contexte puis
	// partagée par toutes ses racines Vue : aucun code ne doit dépendre de la
	// Pinia « active » de Pinia, qui est globale au document et dépend de l'ordre
	// de montage des racines.
	application.pinia = createPinia()
	application.bindStore = (useStoreDefinition) => useStoreDefinition(application.pinia)

	application.conf = {
		getSpace: () => globalConfiguration.space ?? null,
		getTemplateColors: () => globalConfiguration.templateColors ?? [],
		getTimezones: () => globalConfiguration.timezones ?? {},
		getLanguage: () => globalConfiguration.language ?? null,
		getUser: () => globalConfiguration.user ?? null,
		getAcl: () => globalConfiguration.acl ?? null,
		getExtensions: () => globalConfiguration.extensions ?? [],
		getCsrfToken: () => globalConfiguration.csrfToken ?? null,
		getMarkdown: () => globalConfiguration.markdown ?? {},
	}
	application.stores = {}
	application.pubsub = new PubSub()
	application.tools = initAndGetTools(application)
	application.api = Api.getApi(application)
	application.acl = Acl.getAcl(application)

	return application
}

// Contexte partagé par toutes les racines Vue d'une même page.
// Il est créé au premier montage, puis réutilisé par les composants de page.
let pageApplication = null

export function getPageApplication(globalConfiguration = {}) {
	pageApplication ??= createApplicationContext(globalConfiguration)
	return pageApplication
}

export function useApplication() {
	const application = inject(applicationKey)

	if (application === undefined) {
		throw new Error('Le contexte de l’application n’est pas disponible.')
	}

	return application
}
