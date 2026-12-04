/**
 * Mots-clés du langage de scénarios.
 *
 * Cette liste reflète `Lexer::KEYWORDS` côté PHP. Elle est isolée du module
 * CodeMirror pour rester utilisable par les tests et le constructeur
 * d'autocomplétion sans charger l'éditeur.
 */
export const SCENARIO_KEYWORDS = [
	'if', 'elseif', 'else', 'foreach', 'for', 'while', 'as', 'return',
	'break', 'continue', 'function', 'and', 'or', 'not', 'in',
	'stop', 'fail', 'true', 'false', 'null',
]
