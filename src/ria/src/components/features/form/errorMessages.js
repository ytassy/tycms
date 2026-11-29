/** Messages français des codes de validation renvoyés par le serveur. */
export const USER_FORM_ERROR_MESSAGES = {
	required: 'Ce champ est obligatoire.',
	invalid_email: 'Adresse e-mail invalide.',
	invalid_type: 'Valeur invalide.',
	too_long: 'La valeur est trop longue.',
	invalid_option: 'Ce choix n’est plus disponible.',
	out_of_range: 'Valeur hors limites.',
	invalid_step: 'Valeur non autorisée.',
	unavailable_type: 'Ce type de question n’est pas disponible.',
	unknown_question: 'Question inconnue.',
}

export function userFormErrorMessage(code) {
	return USER_FORM_ERROR_MESSAGES[code] ?? 'Valeur invalide.'
}
