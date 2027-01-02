/**
 * Transforme le HTML de preview pour rendre les shortcodes DIAGRAM avec le
 * moteur Mermaid du Core. Le source Markdown et le HTML enregistré restent,
 * eux, inchangés.
 */
export function renderMarkdownPreview(html, options = {}) {
	if (options.previewMermaid !== true || typeof document === 'undefined') return html

	const diagrams = []
	const source = typeof options.source === 'string' ? options.source : ''
	if (source !== '') {
		source.replace(
			/\[\[DIAGRAM(?:,[^\]]*)?\]\]([\s\S]*?)\[\[\/DIAGRAM\]\]/gi,
			(_match, code) => {
				diagrams.push(String(code).trim())
				return ''
			},
		)
	}

	let diagramIndex = 0
	return html.replace(
		/\[\[DIAGRAM(?:,([^\]]*))?\]\]([\s\S]*?)\[\[\/DIAGRAM\]\]/gi,
		(match, _options, htmlSource) => {
			const rawSource = diagrams[diagramIndex++] ?? cleanRenderedSource(htmlSource)
			const decoded = decodeHtml(String(rawSource).trim())
			if (decoded === '') return match
			const escaped = escapeHtml(decoded)
			const id = `tytools-mermaid-${Math.random().toString(16).slice(2)}`

			return `<div id="${id}" class="tytools-mermaid" style="width:95%;max-width:100%;margin-left:auto;margin-right:auto" data-shortcode-diagram="1" data-show-details="0" data-mermaid-look="auto" data-mermaid-theme="auto" data-mermaid-sketch="1" data-mermaid-wrap-width="120"><pre class="tytools-mermaid-source" hidden>${escaped}</pre><div class="tytools-mermaid-output" role="img" aria-label="Diagramme Mermaid">Diagramme Mermaid : activez JavaScript pour l’afficher.</div></div>`
		},
	)
}

function cleanRenderedSource(value) {
	return String(value)
		.replace(/<br\s*\/?>/gi, '\n')
		.replace(/<\/?(?:p|span|div)[^>]*>/gi, '')
}

function decodeHtml(value) {
	const textarea = document.createElement('textarea')
	textarea.innerHTML = value
	return textarea.value
}

function escapeHtml(value) {
	return String(value).replace(/[&<>"']/g, character => ({
		'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
	})[character])
}
