/** Messages français des codes de validation renvoyés par le serveur. */
export const USER_FORM_ERROR_MESSAGES = {
	required: 'Ce champ est obligatoire.',
	invalid_email: 'Adresse e-mail invalide.',
	invalid_type: 'Valeur invalide.',
	too_long: 'La valeur est trop longue.',
	too_short: 'La valeur est trop courte.',
	invalid_option: 'Ce choix n’est plus disponible.',
	out_of_range: 'Valeur hors limites.',
	invalid_step: 'Valeur non autorisée.',
	invalid_url: 'Adresse web invalide : seuls http et https sont acceptés.',
	invalid_color: 'Couleur invalide.',
	invalid_country: 'Code pays invalide.',
	invalid_telephone: 'Numéro de téléphone invalide.',
	invalid_date: 'Date invalide.',
	invalid_time: 'Heure invalide.',
	invalid_datetime: 'Date et heure invalides.',
	unavailable_type: 'Ce type de question n’est pas disponible.',
	unknown_question: 'Question inconnue.',
}

export function userFormErrorMessage(code) {
	return USER_FORM_ERROR_MESSAGES[code] ?? 'Valeur invalide.'
}
