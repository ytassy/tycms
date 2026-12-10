// Pages d'administration fournies par les extensions.
//
// Une page déclare un composant Vue et une route du shell admin. Le shell monte
// le composant dans sa zone de contenu et ajoute la route au routeur ; il ne
// recharge pas l'écran autonome de l'extension. Le registre valide la forme et
// ne décide jamais d'un droit : le shell filtre l'affichage avec l'ACL et les
// extensions chargées, et le contrôleur de la page refait son contrôle serveur.

const pages = new Map();
const sections = new Map();
const routeNames = new Set();
const routePaths = new Set();

const RESERVED_SECTION_IDS = new Set(['site', 'users']);
const MAX_PAGES = 100;
const MAX_PAGES_PER_SECTION = 30;

const PAGE_ID = /^[a-z][a-z0-9_.-]{0,59}$/;
const SECTION_ID = /^[a-z][a-z0-9_-]{0,39}$/;
const ICON_CLASSES = /^fa-[a-z0-9-]+(?: fa-[a-z0-9-]+)*$/;
const PERMISSION = /^[A-Za-z][A-Za-z0-9_]*(?:__[A-Za-z0-9_]+)*$/;
const EXTENSION_ID = /^(?:plg|mod|tpl)_[a-z][a-z0-9_]*$/;
const ROUTE_PATH = /^\/[A-Za-z0-9_\-/:.()+\\]*$/;

function fail(message) {
    throw new Error(`Page d’administration invalide : ${message}`);
}

function isPlainObject(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function readLabel(value, subject) {
    if (typeof value !== 'string') fail(`${subject} sans libellé.`);

    const label = value.trim();
    if (label.length === 0 || label.length > 80) {
        fail(`${subject} dont le libellé doit contenir entre 1 et 80 caractères.`);
    }

    return label;
}

function readPermission(value, subject) {
    if (value === undefined || value === null || value === '') return null;
    if (typeof value !== 'string' || !PERMISSION.test(value)) {
        fail(`${subject} avec une permission invalide.`);
    }

    return value;
}

function readExtension(value, subject) {
    if (value === undefined || value === null || value === '') return null;
    if (typeof value !== 'string' || !EXTENSION_ID.test(value)) {
        fail(`${subject} avec un identifiant d’extension invalide.`);
    }

    return value;
}

function readIcon(value, subject) {
    if (value === undefined || value === null || value === '') return null;
    if (typeof value !== 'string' || !ICON_CLASSES.test(value)) {
        fail(`${subject} avec une icône invalide.`);
    }

    return value;
}

function readRoute(value, pageId) {
    if (typeof value !== 'string' || value.length === 0 || value.length > 200) {
        fail(`la page ${pageId} doit avoir une route.`);
    }

    if (!ROUTE_PATH.test(value) || value.includes('//') || value.split('/').includes('..')) {
        fail(`la route de la page ${pageId} est invalide.`);
    }

    if (/[\s"'<>]/.test(value) || value.includes('#')) {
        fail(`la route de la page ${pageId} est invalide.`);
    }

    return value;
}

function readSection(value, pageId) {
    if (!isPlainObject(value)) fail(`la page ${pageId} doit déclarer une section.`);

    if (typeof value.id !== 'string' || !SECTION_ID.test(value.id)) {
        fail(`la section de la page ${pageId} a un identifiant invalide.`);
    }

    if (RESERVED_SECTION_IDS.has(value.id)) {
        fail(`la section ${value.id} est réservée au Core.`);
    }

    const section = {
        id: value.id,
        label: readLabel(value.label, `section ${value.id}`),
        order: Number.isFinite(value.order) ? value.order : 100,
        defaultOpen: value.defaultOpen !== false,
        permission: readPermission(value.permission, `section ${value.id}`),
        extension: readExtension(value.extension, `section ${value.id}`),
    };

    const existing = sections.get(section.id);
    if (existing === undefined) {
        sections.set(section.id, Object.freeze(section));
    } else if (existing.label !== section.label
        || existing.order !== section.order
        || existing.defaultOpen !== section.defaultOpen
        || existing.permission !== section.permission
        || existing.extension !== section.extension) {
        fail(`la section ${section.id} est déclarée avec des valeurs différentes.`);
    }

    return sections.get(section.id);
}

/**
 * Déclarer une page d'administration fournie par une extension.
 *
 * @param {{
 *   id: string,
 *   label: string,
 *   route: string,
 *   section: {
 *     id: string,
 *     label: string,
 *     order?: number,
 *     defaultOpen?: boolean,
 *     permission?: string,
 *     extension?: string
 *   },
 *   component: object|Function,
 *   icon?: string,
 *   order?: number,
 *   permission?: string,
 *   extension?: string,
 *   props?: object,
 *   hidden?: boolean
 * }} page
 */
export function registerAdminPage(page) {
    if (pages.size >= MAX_PAGES) fail(`le nombre maximum de ${MAX_PAGES} pages est atteint.`);
    if (!isPlainObject(page)) fail('la page doit être un objet.');

    if (typeof page.id !== 'string' || !PAGE_ID.test(page.id)) fail('identifiant de page invalide.');
    if (pages.has(page.id)) fail(`la page ${page.id} est déjà enregistrée.`);

    const route = readRoute(page.route, page.id);
    if (routePaths.has(route)) fail(`la route ${route} est déjà enregistrée.`);
    routePaths.add(route);

    if (page.component === null || (typeof page.component !== 'object' && typeof page.component !== 'function')) {
        fail(`la page ${page.id} doit fournir un composant Vue.`);
    }

    const routeName = `admin-ext-${page.id.replace(/\./g, '-')}`;
    if (routeNames.has(routeName)) fail(`la route ${routeName} est déjà enregistrée.`);
    routeNames.add(routeName);

    const section = readSection(page.section, page.id);
    const sectionPages = [...pages.values()].filter(item => item.section.id === section.id);
    if (sectionPages.length >= MAX_PAGES_PER_SECTION) {
        fail(`la section ${section.id} dépasse ${MAX_PAGES_PER_SECTION} pages.`);
    }

    const normalized = Object.freeze({
        id: page.id,
        label: readLabel(page.label, `page ${page.id}`),
        icon: readIcon(page.icon, `page ${page.id}`),
        order: Number.isFinite(page.order) ? page.order : 100,
        permission: readPermission(page.permission, `page ${page.id}`),
        extension: readExtension(page.extension, `page ${page.id}`),
        route,
        routeName,
        component: page.component,
        props: isPlainObject(page.props) ? Object.freeze({ ...page.props }) : Object.freeze({}),
        hidden: page.hidden === true,
        section,
    });

    pages.set(normalized.id, normalized);
}

/** Toutes les pages, y compris les routes internes masquées, triées pour le shell. */
export function getAdminPages() {
    return Object.freeze([...pages.values()].sort((left, right) =>
        left.section.order - right.section.order
        || left.order - right.order
        || left.id.localeCompare(right.id)));
}

export function getAdminPage(id) {
    return pages.get(id) ?? null;
}

/** Sections et pages visibles dans la barre latérale. */
export function getAdminPageSections() {
    const visible = getAdminPages().filter(page => !page.hidden);
    const grouped = new Map();

    for (const page of visible) {
        if (!grouped.has(page.section.id)) {
            grouped.set(page.section.id, { ...page.section, items: [] });
        }
        grouped.get(page.section.id).items.push(page);
    }

    return Object.freeze([...grouped.values()]
        .sort((left, right) => left.order - right.order || left.id.localeCompare(right.id))
        .map(section => Object.freeze({ ...section, items: Object.freeze(section.items) })));
}
