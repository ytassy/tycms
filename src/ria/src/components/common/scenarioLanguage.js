import { StreamLanguage } from '@codemirror/language'
import { SCENARIO_KEYWORDS } from './scenarioKeywords.js'

const KEYWORDS = new Set(SCENARIO_KEYWORDS)

function initialState() {
	return {
		blockComment: false,
		inNamespace: false,
		depth: 0,
	}
}

/**
 * Coloration du langage maison des scénarios.
 *
 * Le tokenizer reste volontairement simple : il reconnaît les éléments utiles
 * à la lecture (commentaires, chaînes, nombres, variables, `namespace::nom`,
 * mots-clés et opérateurs) et suit la profondeur des accolades pour une
 * indentation de base.
 */
export const scenarioLanguage = StreamLanguage.define({
	name: 'tycms-scenario',
	startState: initialState,
	copyState: state => ({ ...state }),

	token(stream, state) {
		// Un commentaire de bloc peut traverser plusieurs lignes.
		if (state.blockComment) {
			if (stream.skipTo('*/')) {
				stream.match('*/')
				state.blockComment = false
			} else {
				stream.skipToEnd()
			}

			return 'comment'
		}

		if (stream.eatSpace()) return null

		if (stream.match('//')) {
			stream.skipToEnd()

			return 'comment'
		}

		if (stream.match('/*')) {
			state.blockComment = true

			if (stream.skipTo('*/')) {
				stream.match('*/')
				state.blockComment = false
			} else {
				stream.skipToEnd()
			}

			return 'comment'
		}

		// Chaînes sur une seule ligne, avec les échappements du lexer.
		if (stream.match(/^"(?:[^"\\]|\\.)*"?/)) return 'string'
		if (stream.match(/^'(?:[^'\\]|\\.)*'?/)) return 'string'

		if (stream.match(/^\d+(?:\.\d+)?/)) return 'number'

		if (stream.match(/^\$[A-Za-z_]\w*/)) return 'variableName'

		if (stream.match(/^[A-Za-z_]\w*/)) {
			const word = stream.current()

			if (KEYWORDS.has(word)) return 'keyword'

			// `str::length` : le préfixe est un espace de noms, le nom qui suit
			// une fonction. Le `::` est consommé avec le préfixe.
			if (stream.match('::')) {
				state.inNamespace = true

				return 'namespace'
			}

			if (state.inNamespace) {
				state.inNamespace = false

				return 'variableName.function'
			}

			return 'variableName'
		}

		if (stream.match(/^(?:\?->|\?\?|::|=>|->|\*\*|==|!=|<=|>=|\.=)/)) return 'operator'

		if (stream.match(/^[{}()[\]]/)) {
			const char = stream.current()

			if (char === '{') state.depth++
			else if (char === '}') state.depth = Math.max(0, state.depth - 1)

			return 'punctuation'
		}

		if (stream.match(/^[;,.:?+\-*/%=<>]/)) return 'operator'

		stream.next()

		return null
	},

	indent(state, textAfter, context) {
		// La ligne qui ferme un bloc s'aligne sur l'accolade ouvrante.
		const closing = /^\s*\}/.test(textAfter)
		const depth = Math.max(0, state.depth - (closing ? 1 : 0))

		// `context.unit` vaut la largeur d'une tabulation : le retrait suit
		// l'unité de l'éditeur au lieu d'un nombre de colonnes fixe.
		return depth * (context?.unit ?? 1)
	},

	languageData: {
		commentTokens: { line: '//', block: { open: '/*', close: '*/' } },
	},
})
