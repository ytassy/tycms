// Chemins de fragment des pages Core du shell d'administration.
//
// La clé est l'identifiant stable de page utilisé par le shell et les menus ;
// le chemin suit les groupes de la barre latérale. Les pages d'extension
// gardent leur propre route déclarée par registerAdminPage().

export const ADMIN_PAGE_PATHS = Object.freeze({
	dashboard: '/dashboard',

	system_information: '/system/information',
	system_updates: '/system/updates',
	system_extensions: '/system/extensions',
	system_works: '/system/works',
	system_redirects: '/system/redirects',
	journal: '/system/journals',
	ty_catalog: '/system/catalogs',

	spaces: '/administration/spaces',
	admin_extensions: '/administration/extensions',
	languages: '/administration/languages',
	email_templates: '/administration/email-templates',
	ai: '/administration/ai',
	fonts: '/administration/fonts',
	sso_providers: '/administration/sso',

	menus: '/content/menus',
	pages: '/content/pages',
	medias: '/content/medias',
	forms: '/content/forms',
	automation: '/content/automations',
	dataviz: '/content/dataviz',

	roles: '/users/roles',
	users: '/users',
	user_assignments: '/users/assignments',
	user_groups: '/users/groups',
	service_accounts: '/users/service-accounts',
})

export function adminPagePath(page) {
	return ADMIN_PAGE_PATHS[page] ?? null
}
