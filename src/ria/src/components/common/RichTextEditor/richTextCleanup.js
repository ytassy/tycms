/**
 * Corrections appliquées à un contenu collé dans l’éditeur de texte riche.
 *
 * Chaque fonction reçoit un conteneur DOM vivant (le corps de l’éditeur) et le
 * modifie sur place, dans une transaction d’annulation unique décidée par le
 * composant. Aucune dépendance à TinyMCE : les attributs internes `data-mce-*`
 * et les marqueurs de sélection sont préservés.
 */

export const CONTENT_CLEANUP_RULES = [
	{
		id: 'unwrap',
		label: 'Dérouler les paragraphes dans les listes et les cellules',
		hint: 'Transforme un <li><p>Texte</p></li> en <li>Texte</li>. Utile après un collage Word ou PDF.',
	},
	{
		id: 'empty',
		label: 'Supprimer les blocs vides',
		hint: 'Retire les <p></p>, <p><br></p>, <p>&nbsp;</p>, puis les listes devenues vides.',
	},
	{
		id: 'office',
		label: 'Retirer les résidus Word et Office',
		hint: 'Déroule <font> et <o:p>, retire les classes Mso…, les attributs vides et lang.',
	},
	{
		id: 'div',
		label: 'Convertir les div de texte en paragraphes',
		hint: 'Comme un collage Google Docs : <div>Texte</div> devient <p>Texte</p>.',
	},
	{
		id: 'edges',
		label: 'Nettoyer les bords de bloc',
		hint: 'Supprime les espaces et &nbsp; en trop au début et à la fin, ainsi que les <br> finaux.',
	},
	{
		id: 'blockAttributes',
		label: 'Retirer tous les attributs des titres, paragraphes, listes et div',
		hint: 'Supprime aussi les classes et dir : à réserver au contenu collé, et nécessaire pour dérouler un paragraphe stylé.',
	},
	{
		id: 'pasteAttributes',
		label: 'Retirer aria-label et les attributs data-*',
		hint: 'Ils ne sont pas conservés à l’enregistrement.',
	},
]

export const DEFAULT_CLEANUP_OPTIONS = {
	unwrap: true,
	empty: true,
	office: true,
	div: true,
	edges: true,
	blockAttributes: false,
	pasteAttributes: true,
}

/** Éléments de bloc : arrêtent la recherche du texte de bord et le déroulage. */
const BLOCK_TAGS = new Set([
	'ADDRESS', 'ARTICLE', 'ASIDE', 'BLOCKQUOTE', 'DIV', 'DL', 'FIELDSET', 'FIGCAPTION',
	'FIGURE', 'FOOTER', 'FORM', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HEADER', 'HR', 'LI',
	'MAIN', 'NAV', 'OL', 'P', 'PRE', 'SECTION', 'SCRIPT', 'STYLE', 'TABLE', 'UL',
])

const EDGE_BLOCK_SELECTOR = 'p, li, td, th, div, blockquote, h1, h2, h3, h4, h5, h6, dt, dd, figcaption'

/** Éléments dont les espaces internes sont significatifs. */
const EDGE_SKIP_TAGS = new Set(['PRE', 'CODE'])

const EMPTY_BLOCK_TAGS = ['p', 'div', 'li', 'ul', 'ol']

/** Attributs booléens : une valeur vide est volontaire et ne doit pas être retirée. */
const BOOLEAN_ATTRIBUTES = new Set([
	'allowfullscreen', 'autoplay', 'checked', 'controls', 'default', 'disabled', 'hidden',
	'loop', 'multiple', 'muted', 'novalidate', 'open', 'playsinline', 'readonly', 'required',
	'reversed', 'selected',
])

/** Marqueurs internes de l’éditeur : sélection, bookmarks et éléments factices. */
function isInternal(element) {
	if (element.hasAttribute('data-mce-type')
		|| element.hasAttribute('data-mce-bogus')
		|| element.hasAttribute('data-mce-selected')
		|| element.hasAttribute('data-jodit-selection_marker')
		|| element.hasAttribute('data-jodit-temp')) {
		return true
	}

	for (const attribute of element.attributes) {
		if (attribute.name.startsWith('data-jodit-')) return true
	}

	return false
}

/** Un attribut qui ne sera pas conservé à l’enregistrement. */
function hasOnlyJunkAttributes(element) {
	for (const attribute of element.attributes) {
		const name = attribute.name.toLowerCase()

		if (name.startsWith('data-mce-') || name.startsWith('data-jodit-')) continue

		const value = (attribute.value || '').trim()
		if (value === '') continue
		if (name === 'lang') continue
		if (name === 'class' && value.split(/\s+/).every(token => /^mso/i.test(token))) continue

		return false
	}

	return true
}

/** Vrai quand l’élément ne contient aucun autre bloc HTML. */
function hasOnlyInlineChildren(element) {
	for (const child of element.children) {
		if (BLOCK_TAGS.has(child.tagName)) return false
	}

	return true
}

/** Remplace un élément par ses enfants, sans perdre leur contenu. */
function unwrap(element) {
	const parent = element.parentNode
	if (!parent) return

	while (element.firstChild) parent.insertBefore(element.firstChild, element)
	parent.removeChild(element)
}

/** Vrai pour une source d’image relative au site : `/medias/…` ou chemin local. */
function isRelativeMedia(source) {
	return !source.startsWith('//') && !/^[a-z][a-z0-9+.-]*:/i.test(source)
}

/** Images dont la source ne survivra pas au sanitizer (non relative au site). */
export function countExternalImages(root) {
	let count = 0

	for (const image of root.querySelectorAll('img')) {
		const source = (image.getAttribute('src') || image.getAttribute('data-mce-src') || image.getAttribute('data-jodit-src') || image.getAttribute('data-src') || '').trim()
		if (source === '' || isRelativeMedia(source)) continue
		count++
	}

	return count
}

/** Nombre de tableaux du contenu, avant toute modification. */
export function countTables(root) {
	return root.querySelectorAll('table').length
}

/**
 * Applique les corrections choisies au contenu.
 *
 * @param {Element} root corps de l’éditeur ou tout conteneur DOM
 * @param {object} options clés de DEFAULT_CLEANUP_OPTIONS
 */
export function cleanRichText(root, options = {}) {
	const selected = { ...DEFAULT_CLEANUP_OPTIONS, ...options }

	if (selected.office) removeOfficeResidues(root)
	if (selected.pasteAttributes) removePasteAttributes(root)
	if (selected.blockAttributes) stripBlockAttributes(root)
	if (selected.unwrap) unwrapListParagraphs(root)
	if (selected.div) divsToParagraphs(root)
	if (selected.empty) removeEmptyBlocks(root)
	if (selected.edges) trimBlockEdges(root)

	// Un span vide ne sert à rien : il vient du collage et reste invisible.
	removeEmptySpans(root)
}

/** Déroule <font>, <o:p> et les balises Office, puis nettoie classes et attributs vides. */
function removeOfficeResidues(root) {
	for (const element of [...root.querySelectorAll('*')]) {
		if (isInternal(element)) continue

		const tag = element.tagName
		if (tag === 'FONT' || tag === 'O:P' || /^(?:W|ST1|M|V):/.test(tag)) unwrap(element)
	}

	for (const element of root.querySelectorAll('*')) {
		if (isInternal(element)) continue

		element.removeAttribute('lang')
		cleanClassAttribute(element)

		for (const attribute of [...element.attributes]) {
			const name = attribute.name.toLowerCase()

			if (name.startsWith('data-mce-') || name.startsWith('data-jodit-') || name === 'alt') continue
			if (BOOLEAN_ATTRIBUTES.has(name)) continue
			if ((attribute.value || '').trim() !== '') continue

			element.removeAttribute(attribute.name)
		}
	}
}

/** Retire les classes Mso… d’un élément, puis la classe devenue vide. */
function cleanClassAttribute(element) {
	const value = element.getAttribute('class')
	if (value === null) return

	const tokens = value.split(/\s+/).filter(token => token !== '' && !/^mso/i.test(token))
	if (tokens.length > 0) element.setAttribute('class', tokens.join(' '))
	else element.removeAttribute('class')
}

/** Retire aria-* et data-* de collage, sans toucher aux marqueurs data-mce-*. */
function removePasteAttributes(root) {
	for (const element of root.querySelectorAll('*')) {
		if (isInternal(element)) continue

		for (const attribute of [...element.attributes]) {
			const name = attribute.name.toLowerCase()

			if (name.startsWith('data-mce-') || name.startsWith('data-jodit-')) continue
			if (name.startsWith('data-') || name.startsWith('aria-')) element.removeAttribute(attribute.name)
		}
	}
}

/** Retire tous les attributs des blocs visés, comme l’ancien nettoyage par expressions régulières. */
function stripBlockAttributes(root) {
	for (const element of root.querySelectorAll('p, li, ul, ol, h1, h2, h3, h4, h5, h6, div')) {
		if (isInternal(element)) continue

		for (const attribute of [...element.attributes]) element.removeAttribute(attribute.name)
	}
}

/** Déroule le paragraphe ou div unique et purement inline d’une liste ou d’une cellule. */
function unwrapListParagraphs(root) {
	for (const container of root.querySelectorAll('li, td, th')) {
		if (isInternal(container)) continue

		const blocks = [...container.children].filter(child => child.tagName === 'P' || child.tagName === 'DIV')

		// Plusieurs paragraphes : le contenu est réellement structuré, ne rien dérouler.
		if (blocks.length !== 1) continue

		const block = blocks[0]
		if (isInternal(block) || !hasOnlyJunkAttributes(block) || !hasOnlyInlineChildren(block)) continue

		unwrap(block)
	}
}

/** Convertit les div de collage en paragraphes, ou les déroule s’ils contiennent des blocs. */
function divsToParagraphs(root) {
	for (const div of [...root.querySelectorAll('div')]) {
		if (isInternal(div) || !hasOnlyJunkAttributes(div)) continue

		if (hasOnlyInlineChildren(div)) {
			const paragraph = div.ownerDocument.createElement('p')
			while (div.firstChild) paragraph.appendChild(div.firstChild)
			div.replaceWith(paragraph)
			continue
		}

		// Un div sans attribut qui ne contient que des blocs est un simple conteneur de collage.
		unwrap(div)
	}
}

/** Supprime les blocs sans texte ni média, puis les listes qu’ils laissent vides. */
function removeEmptyBlocks(root) {
	for (const tag of EMPTY_BLOCK_TAGS) {
		for (const block of [...root.querySelectorAll(tag)]) {
			if (isInternal(block)) continue

			// Une ancre nommée porte une cible de lien : elle doit survivre.
			if (block.querySelector('img, video, iframe, audio, hr, a[id]')) continue
			if (block.textContent.trim() !== '') continue

			block.remove()
		}
	}
}

/** Retire les espaces et &nbsp; aux bords des blocs, ainsi que les <br> finaux. */
function trimBlockEdges(root) {
	for (const block of root.querySelectorAll(EDGE_BLOCK_SELECTOR)) {
		if (isInternal(block) || EDGE_SKIP_TAGS.has(block.tagName)) continue

		removeTrailingBreaks(block)
		trimEdge(block, 'start')
		trimEdge(block, 'end')
		removeTrailingBreaks(block)
	}
}

/** Retire les <br> qui terminent un bloc, en ignorant les espaces avant eux. */
function removeTrailingBreaks(block) {
	let node = block.lastChild

	while (node) {
		if (node.nodeType === 3 && node.nodeValue.trim() === '') {
			node = node.previousSibling
			continue
		}

		if (node.nodeType === 1 && node.tagName === 'BR' && !isInternal(node)) {
			const previous = node.previousSibling
			block.removeChild(node)
			node = previous
			continue
		}

		break
	}
}

/** Premier (ou dernier) nœud texte du flux inline d’un bloc. */
function edgeTextNode(block, side) {
	let node = side === 'start' ? block.firstChild : block.lastChild

	while (node) {
		if (node.nodeType === 3) return node
		if (node.nodeType !== 1) return null
		if (BLOCK_TAGS.has(node.tagName) || EDGE_SKIP_TAGS.has(node.tagName) || isInternal(node)) return null
		if (node.tagName === 'BR') return null

		node = side === 'start' ? node.firstChild : node.lastChild
	}

	return null
}

/** Supprime les espaces de bord d’un bloc, en descendant dans les éléments inline. */
function trimEdge(block, side) {
	// La borne évite une boucle si un nœud vide est remplacé par un autre.
	for (let guard = 0; guard < 50; guard++) {
		const text = edgeTextNode(block, side)
		if (!text) return

		const value = text.nodeValue
		const trimmed = side === 'start'
			? value.replace(/^[\s\u00a0]+/, '')
			: value.replace(/[\s\u00a0]+$/, '')

		if (trimmed === value) return

		if (trimmed !== '') {
			text.nodeValue = trimmed
			return
		}

		// Le nœud ne contenait que des espaces : le retirer et recommencer.
		const parent = text.parentNode
		parent.removeChild(text)

		if (parent === block) continue

		// Un conteneur inline devenu vide est retiré pour atteindre le texte suivant.
		if (parent.childNodes.length === 0 && parent.tagName !== 'A') {
			parent.remove()
			continue
		}

		return
	}
}

/** Supprime les spans vides, sauf les marqueurs internes et les icônes éventuelles. */
function removeEmptySpans(root) {
	for (const span of [...root.querySelectorAll('span')]) {
		if (isInternal(span)) continue
		if (span.textContent.trim() !== '' || span.children.length > 0) continue

		span.remove()
	}
}

/**
 * Uniformise la présentation des tableaux avec les attributs conservés à
 * l’enregistrement (`style` sur `<table>` n’est pas repris par le sanitizer).
 */
export function formatTables(root) {
	const tables = [...root.querySelectorAll('table')]

	for (const table of tables) {
		if (isInternal(table)) continue

		table.removeAttribute('style')
		table.removeAttribute('data-mce-style')
		table.removeAttribute('data-jodit-style')
		table.setAttribute('border', '1')
		table.setAttribute('cellpadding', '5')
		table.setAttribute('cellspacing', '0')
		table.setAttribute('width', '100%')
		table.setAttribute('align', 'center')
	}

	return tables.length
}
