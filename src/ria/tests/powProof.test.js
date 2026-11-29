import assert from 'node:assert/strict'
import { test } from 'node:test'
import { findNonce, hasLeadingZeroBits, sha256Bytes } from '../src/components/features/form/powProof.js'

const hex = bytes => Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('')

test('le SHA-256 produit les octets ASCII attendus', () => {
	assert.equal(
		hex(sha256Bytes('abc')),
		'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad',
	)
	assert.equal(
		hex(sha256Bytes('abc:0')),
		'5f36efce86f68877cee18fda5637abb2a1bb409f4326cc741fdf13200aa26980',
	)
})

test('les bits partiels du dernier octet sont contrôlés', () => {
	const digest = new Uint8Array(32)
	digest[0] = 0
	digest[1] = 0x40

	assert.equal(hasLeadingZeroBits(digest, 8), true)
	assert.equal(hasLeadingZeroBits(digest, 9), true)
	assert.equal(hasLeadingZeroBits(digest, 10), false)
	assert.equal(hasLeadingZeroBits(new Uint8Array(32), 64), true)
})

test('le nonce trouvé satisfait la difficulté et le contrat PHP', () => {
	const nonce = findNonce('test-challenge', 8)

	assert.equal(nonce, '44')
	assert.equal(
		hex(sha256Bytes(`test-challenge:${nonce}`)),
		'00723b5104573a77ed6ce6a25e4b6092ce3b5d5e1a5c0d1bf9c88385b1db159f',
	)
})
