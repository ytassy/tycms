/**
 * Worker du captcha PoW.
 *
 * Il ne reçoit que le challenge et la difficulté, ne fait aucune requête et
 * n'embarque aucune dépendance externe. Le calcul quitte le thread principal
 * pour laisser l'interface répondre pendant la recherche du nonce.
 */
import { findNonce } from './powProof.js'

self.onmessage = event => {
	const challenge = event.data?.challenge
	const difficulty = event.data?.difficulty

	if (typeof challenge !== 'string' || challenge === ''
		|| !Number.isInteger(difficulty) || difficulty < 0 || difficulty > 64) {
		self.postMessage({ error: 'invalid_challenge' })
		return
	}

	try {
		self.postMessage({ nonce: findNonce(challenge, difficulty) })
	} catch {
		self.postMessage({ error: 'proof_failed' })
	}
}
