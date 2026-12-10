// Sections ajoutées par les extensions à la barre latérale de l'administration.
//
// Les extensions appellent registerAdminSidebarSection() depuis leur
// registerFrontend(), avant le montage de la racine Vue. Le registre valide la
// forme des sections et des liens ; il ne décide jamais d'un droit. Le shell
// filtre ensuite l'affichage avec l'ACL et la liste des extensions chargées, et
// la route cible reste responsable de l'autorisation serveur.

const sections = new Map();

// Les identifiants des sections Core sont réservés : une extension ne peut pas
// remplacer ou masquer une rubrique existante.
const RESERVED_SECTION_IDS = new Set(['site', 'users']);

const MAX_SECTIONS = 20;
const MAX_ITEMS_PER_SECTION = 30;

const SECTION_ID = /^[a-z][a-z0-9_-]{0,39}$/;
const ITEM_ID = /^[a-z][a-z0-9_-]{0,39}$/;
const ICON_CLASSES = /^fa-[a-z0-9-]+(?: fa-[a-z0-9-]+)*$/;
const PERMISSION = /^[A-Za-z][A-Za-z0-9_]*(?:__[A-Za-z0-9_]+)*$/;
const EXTENSION_ID = /^(?:plg|mod|tpl)_[a-z][a-z0-9_]*$/;

function fail(message) {
    throw new Error(`Section de barre latérale invalide : ${message}`);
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

/**
 * Les liens d'extension restent dans l'administration : chemin absolu sous
 * /administrator, sans schéma, sans double slash, sans remontée de dossier.
 * La query et le fragment sont acceptés pour viser une rubrique interne.
 */
function readHref(value, subject) {
    if (typeof value !== 'string' || value.length === 0 || value.length > 300) {
        fail(`${subject} sans URL interne valide.`);
    }

    const path = value.split(/[?#]/, 1)[0];
    if (path !== '/administrator' && !path.startsWith('/administrator/')) {
        fail(`${subject} dont l’URL doit commencer par /administrator.`);
    }

    if (/[\u0000-\u001F\u007F\s"'<>\\]/.test(value) || value.includes('//')) {
        fail(`${subject} dont l’URL contient un caractère interdit.`);
    }

    if (path.split('/').includes('..')) {
        fail(`${subject} dont l’URL remonte un dossier.`);
    }

    return value;
}

function normalizeItem(item, sectionId, seenIds) {
    if (!isPlainObject(item)) fail(`entrée invalide dans la section ${sectionId}.`);

    if (typeof item.id !== 'string' || !ITEM_ID.test(item.id)) {
        fail(`entrée sans identifiant valide dans la section ${sectionId}.`);
    }

    if (seenIds.has(item.id)) {
        fail(`identifiant d’entrée dupliqué dans la section ${sectionId} : ${item.id}.`);
    }

    seenIds.add(item.id);

    const subject = `entrée ${sectionId}/${item.id}`;

    return Object.freeze({
        id: item.id,
        label: readLabel(item.label, subject),
        icon: readIcon(item.icon, subject),
        href: readHref(item.href, subject),
        permission: readPermission(item.permission, subject),
        extension: readExtension(item.extension, subject),
    });
}

/**
 * Déclarer une section de la barre latérale de l'administration.
 *
 * @param {{
 *   id: string,
 *   label: string,
 *   order?: number,
 *   defaultOpen?: boolean,
 *   permission?: string,
 *   extension?: string,
 *   items: Array<{
 *     id: string,
 *     label: string,
 *     href: string,
 *     icon?: string,
 *     permission?: string,
 *     extension?: string
 *   }>
 * }} section
 */
export function registerAdminSidebarSection(section) {
    if (!isPlainObject(section)) fail('la section doit être un objet.');

    if (typeof section.id !== 'string' || !SECTION_ID.test(section.id)) {
        fail('identifiant de section invalide.');
    }

    if (RESERVED_SECTION_IDS.has(section.id)) {
        fail(`l’identifiant ${section.id} est réservé au Core.`);
    }

    if (sections.has(section.id)) {
        fail(`la section ${section.id} est déjà enregistrée.`);
    }

    if (sections.size >= MAX_SECTIONS) {
        fail(`le nombre maximum de ${MAX_SECTIONS} sections est atteint.`);
    }

    const items = section.items;
    if (!Array.isArray(items) || items.length === 0) {
        fail(`la section ${section.id} doit contenir au moins une entrée.`);
    }

    if (items.length > MAX_ITEMS_PER_SECTION) {
        fail(`la section ${section.id} dépasse ${MAX_ITEMS_PER_SECTION} entrées.`);
    }

    const seenItemIds = new Set();
    const normalizedItems = items.map(item => normalizeItem(item, section.id, seenItemIds));

    const order = Number.isFinite(section.order) ? section.order : 100;
    const subject = `section ${section.id}`;

    sections.set(section.id, Object.freeze({
        id: section.id,
        label: readLabel(section.label, subject),
        order,
        defaultOpen: section.defaultOpen !== false,
        permission: readPermission(section.permission, subject),
        extension: readExtension(section.extension, subject),
        items: Object.freeze(normalizedItems),
    }));
}

/** Sections triées pour le shell ; l'ordre est stable pour deux mêmes valeurs. */
export function getAdminSidebarSections() {
    return Object.freeze(
        [...sections.values()].sort((left, right) =>
            left.order - right.order || left.id.localeCompare(right.id)),
    );
}
