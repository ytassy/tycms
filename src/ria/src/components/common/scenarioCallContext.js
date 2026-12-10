/**
 * Repère l'appel de fonction qui entoure le curseur.
 *
 * Le parcours est volontairement textuel : il ignore les chaînes et les
 * commentaires, empile les parenthèses ouvertes et compte les virgules de
 * chaque niveau. Une liste ou une map entre crochets ne compte donc pas ses
 * virgules comme des séparateurs d'arguments, et un appel imbriqué prend le
 * dessus quand le curseur est à l'intérieur.
 *
 * @returns {{id: string, open: number, argumentIndex: number}|null}
 */
export function findScenarioCall(text, pos) {
	const stack = []
	let inString = null
	let inLineComment = false
	let inBlockComment = false

	for (let index = 0; index < pos && index < text.length; index++) {
		const char = text[index]
		const next = text[index + 1]

		if (inLineComment) {
			if (char === '\n') inLineComment = false
			continue
		}

		if (inBlockComment) {
			if (char === '*' && next === '/') {
				inBlockComment = false
				index++
			}
			continue
		}

		if (inString !== null) {
			if (char === '\\') index++
			else if (char === inString) inString = null
			continue
		}

		if (char === '/' && next === '/') {
			inLineComment = true
			index++
			continue
		}

		if (char === '/' && next === '*') {
			inBlockComment = true
			index++
			continue
		}

		if (char === '"' || char === "'") {
			inString = char
			continue
		}

		if (char === '(') {
			stack.push({ open: index, commas: 0, brackets: 0 })
			continue
		}

		if (char === ')') {
			stack.pop()
			continue
		}

		const frame = stack[stack.length - 1]

		if (frame === undefined) continue

		if (char === '[' || char === '{') frame.brackets++
		else if (char === ']' || char === '}') frame.brackets = Math.max(0, frame.brackets - 1)
		else if (char === ',' && frame.brackets === 0) frame.commas++
	}

	const frame = stack[stack.length - 1]

	if (frame === undefined) return null

	const before = text.slice(0, frame.open)
	const match = /([a-z][a-z0-9_]*)\s*::\s*([A-Za-z_]\w*)\s*$/.exec(before)

	if (match === null) return null

	return {
		id: `${match[1]}::${match[2]}`,
		open: frame.open,
		argumentIndex: frame.commas,
	}
}
