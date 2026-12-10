import { selectLocalizedText } from '../../common/localizedText.js'

/**
 * Projette le contenu du brouillon pour la preview de l'éditeur.
 *
 * Les variantes localisées et les libellés d'options sont résolus côté client
 * pour rester réactifs. Une clé `LG_` reste brute : seul le serveur la résout.
 */
export function projectPreviewContent(content, locale) {
	const projected = JSON.parse(JSON.stringify(content ?? { pages: [] }))

	for (const page of projected.pages ?? []) {
		page.title = selectLocalizedText(page.title, locale)

		for (const section of page.sections ?? []) {
			section.title = selectLocalizedText(section.title, locale)

			for (const element of section.elements ?? []) {
				if (element.label !== undefined) element.label = selectLocalizedText(element.label, locale)
				if (element.help !== undefined) element.help = selectLocalizedText(element.help, locale)
				if (element.content !== undefined) element.content = selectLocalizedText(element.content, locale)

				const config = element.config
				if (config && config.label !== undefined) config.label = selectLocalizedText(config.label, locale)
				if (config && config.text !== undefined) config.text = selectLocalizedText(config.text, locale)

				if (Array.isArray(config?.options_source?.options)) {
					for (const option of config.options_source.options) {
						option.label = selectLocalizedText(option.label, locale)
					}
				}

				if (element.ui && element.ui.placeholder !== undefined) {
					element.ui.placeholder = selectLocalizedText(element.ui.placeholder, locale)
				}
			}
		}
	}

	const settings = projected.settings ?? {}
	projected.settings = {
		...settings,
		success_message: selectLocalizedText(settings.success_message, locale),
		previous_label: selectLocalizedText(settings.previous_label, locale),
		next_label: selectLocalizedText(settings.next_label, locale),
	}

	return projected
}

/** Valeurs de départ de la preview, sans toucher au brouillon stocké. */
export function initialPreviewAnswers(content) {
	const answers = {}

	for (const page of content?.pages ?? []) {
		for (const section of page.sections ?? []) {
			for (const element of section.elements ?? []) {
				if (element.kind !== 'question') continue
				if (element.type === 'form.question.legal') {
					answers[element.id] = element.default === true
					continue
				}
				answers[element.id] = element.default !== undefined && element.default !== null
					? element.default
					: (element.type === 'form.question.checkbox' ? [] : null)
			}
		}
	}

	return answers
}
