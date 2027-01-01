import { globalComponents } from './globalComponents.js'

/**
 * Components available in every Vue app under the registered names below.
 * Templates use these names without importing the component locally.
 */
export function registerGlobalComponents(app) {
	for (const [name, component] of Object.entries(globalComponents)) {
		app.component(name, component)
	}
}
