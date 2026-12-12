import assert from 'node:assert/strict'
import { test } from 'node:test'
import { backgroundPositionAxes, canvasStyle, commonStyleIssues, hasLayeredBackground, hasLinkColor, spacingLength, styleFieldLabel } from '../src/components/administrator/pages/pageCommonStyle.js'

test('link color uses a validated inherited variable and accepts template colors', () => {
	for (const value of ['#fff', '#FFFFFF80', 'var(--bs-primary)']) {
		assert.deepEqual(canvasStyle({ style: { link_color: value } }), { '--page-link-color': value })
		assert.equal(hasLinkColor({ style: { link_color: value } }), true)
	}
	for (const value of ['', '#fff;display:none', 'url(https://example.com)', 'var(--brand, red)', '#fff\n', null, 123]) {
		assert.deepEqual(canvasStyle({ style: { link_color: value } }), {})
		assert.equal(hasLinkColor({ style: { link_color: value } }), false)
	}
})

test('canvas applies the same structured spacing, border, background and position fields', () => {
	const style = canvasStyle({ style: {
		margin_top: '-2rem', padding_left: '12px', border_bottom: '1px', border_color: '#abc',
		background_image: '/medias/cover.jpg', background_size: 'cover', position: 'relative', offset_top: '4px',
	} })
	assert.deepEqual(style, {
		marginTop: '-2rem', top: '4px', paddingLeft: '12px', borderWidth: '0', borderBottomWidth: '1px',
		borderStyle: 'solid', borderColor: '#abc', backgroundImage: 'url("/medias/cover.jpg")',
		backgroundRepeat: 'no-repeat', backgroundSize: 'cover', position: 'relative',
	})
})

test('canvas ignores an unsafe background image while editing', () => {
	assert.deepEqual(canvasStyle({ style: { background_image: '/x.jpg");color:red', margin_top: '1px;display:none' } }), {})
})

test('canvas accepts unitless zero for spacing and offsets', () => {
	assert.deepEqual(canvasStyle({ style: { margin_top: '0', padding_left: '0', offset_right: '0' } }), {
		marginTop: '0', paddingLeft: '0', right: '0',
	})
})

test('canvas applies only supported common text alignment', () => {
	assert.equal(canvasStyle({ style: { text_align: 'center' } }).textAlign, 'center')
	assert.deepEqual(canvasStyle({ style: {} }), {})
	assert.deepEqual(canvasStyle({ style: { text_align: 'center;display:none' } }), {})
})

test('les styles incomplets sont signalés avec le même contrat que le serveur', () => {
	const issues = style => commonStyleIssues({ style })

	assert.deepEqual(issues({ margin_bottom: '12' }).map(issue => issue.key), ['margin_bottom'])
	assert.match(issues({ margin_bottom: '12' })[0].message, /longueur/)
	assert.deepEqual(issues({ margin_bottom: '12px', padding_left: '0', border_top: '2rem', offset_right: '4px' }), [])
	assert.deepEqual(issues({ margin_top: '-1rem' }), [])
	assert.deepEqual(issues({ padding_top: '-1rem' }).map(issue => issue.key), ['padding_top'])
	assert.deepEqual(issues({ border_radius: '8px' }), [])
	assert.deepEqual(issues({ color: '#fff', link_color: 'var(--bs-primary)', background_color: '#11223344' }), [])
	assert.deepEqual(issues({ color: 'red' }).map(issue => issue.key), ['color'])
	assert.deepEqual(issues({ background_image: '/medias/cover.jpg', background_image_opacity: '50' }), [])
	assert.deepEqual(issues({ background_image: '../cover.jpg', background_image_opacity: '101' }).map(issue => issue.key), ['background_image', 'background_image_opacity'])
	assert.deepEqual(issues({ background_position: '25% 75%', background_size: 'cover', text_align: 'center', position: 'sticky' }), [])
	assert.deepEqual(issues({ margin_top: '' }), [])
	assert.deepEqual(issues({ margin_top: 12 }).map(issue => issue.key), ['margin_top'])
	assert.deepEqual(issues({ inconnu: '1px' }).map(issue => issue.key), ['inconnu'])
	assert.deepEqual(commonStyleIssues({}), [])
	assert.deepEqual(commonStyleIssues({ style: null }), [])
})

test('une longueur de style exploitable exclut les pourcentages et les valeurs invalides', () => {
	assert.equal(spacingLength('12px'), '12px')
	assert.equal(spacingLength('1rem'), '1rem')
	assert.equal(spacingLength('-2em'), '-2em')
	assert.equal(spacingLength('-2em', { positive: true }), null)
	assert.equal(spacingLength('10%'), null)
	assert.equal(spacingLength('10%', { allowPercent: true }), '10%')
	assert.equal(spacingLength('0'), '0')
	assert.equal(spacingLength('auto'), null)
	assert.equal(spacingLength(''), null)
	assert.equal(spacingLength(12), null)
})

test('les libellés de style restent lisibles dans le canevas', () => {
	assert.equal(styleFieldLabel('margin_bottom'), 'Marge basse')
	assert.equal(styleFieldLabel('padding_left'), 'Marge intérieure gauche')
	assert.equal(styleFieldLabel('border_top'), 'Bordure haute')
	assert.equal(styleFieldLabel('offset_right'), 'Décalage droite')
	assert.equal(styleFieldLabel('background_image'), 'Image de fond')
})

test('custom background position accepts only X and Y from 0 to 100 percent', () => {
	assert.deepEqual(backgroundPositionAxes('25% 75%'), { x: 25, y: 75 })
	assert.equal(backgroundPositionAxes('101% 50%'), null)
	assert.equal(backgroundPositionAxes('0% -1%'), null)
	assert.equal(canvasStyle({ style: { background_image: '/cover.jpg', background_position: '25% 75%' } }).backgroundPosition, '25% 75%')
})

test('image and tint opacity use separate canvas layers without dimming the content', () => {
	const common = { style: {
		background_color: '#000000', background_image: '/cover.jpg', background_position: '25% 75%',
		background_size: 'cover', background_image_opacity: '60', background_image_tint: '#FFFFFF4D',
	} }
	assert.equal(hasLayeredBackground(common), true)
	assert.deepEqual(canvasStyle(common), {
		backgroundColor: '#000000', isolation: 'isolate', position: 'relative',
		'--page-background-image': 'url("/cover.jpg")', '--page-background-opacity': '0.6',
		'--page-background-position': '25% 75%', '--page-background-size': 'cover',
		'--page-background-tint-color': '#FFFFFF4D',
	})
	assert.equal(hasLayeredBackground({ style: { background_image: '/cover.jpg', background_image_opacity: '100' } }), false)
	assert.equal(hasLayeredBackground({ style: { background_image: '/cover.jpg', background_image_tint: '#FFFFFF00' } }), false)
	assert.equal(hasLayeredBackground({ style: { background_image: '/cover.jpg', background_image_tint: '#FFFFFF4D' } }), true)
	assert.equal(hasLayeredBackground({ style: { background_image: '/cover.jpg', background_image_tint: '#FFFFFF;display:none' } }), false)
	assert.deepEqual(canvasStyle({ style: { background_image: '/child.jpg', background_image_opacity: '50' } }), {
		isolation: 'isolate', position: 'relative', '--page-background-image': 'url("/child.jpg")',
		'--page-background-opacity': '0.5', '--page-background-position': '0% 0%',
		'--page-background-size': 'auto', '--page-background-tint-color': 'transparent',
	})
})
