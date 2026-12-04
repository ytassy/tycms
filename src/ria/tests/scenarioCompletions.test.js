import test from 'node:test'
import assert from 'node:assert/strict'
import {
	buildScenarioCompletionOptions,
	createScenarioCompletionSource,
} from '../src/components/administrator/automation/scenarioCompletions.js'

const directory = {
	builtins: [
		{
			namespace: 'str',
			id: 'str::htmlentities',
			signature: 'str::htmlentities(string $value): string',
			description: 'Convertit les caractères en entités HTML nommées.',
			effect: 'pure',
		},
	],
	actions: [
		{
			id: 'ical::listEvents',
			label: 'Lire un calendrier iCal',
			description: 'Liste les événements d’un flux iCal public.',
			return_type: 'array',
			effect: 'read',
			parameters: [
				{ name: 'url', type: 'string', required: true, label: 'URL du flux', description: 'Adresse du flux.' },
				{ name: 'days_max', type: 'int', required: false, label: 'Jours après', description: 'Horizon.' },
			],
		},
	],
	statements: [
		{ id: 'stop', signature: 'stop(?string $message = null)', description: 'Arrête le scénario avec succès.' },
		{ id: 'fail', signature: 'fail(string $message)', description: 'Arrête le scénario en échec.' },
	],
	contextVariables: [
		{
			name: '$principal',
			description: 'Identité d’exécution fiable.',
			readonly: true,
			fields: [
				{ name: 'id', type: 'int', required: true, description: 'Identifiant du compte.' },
			],
		},
		{
			name: '$input',
			description: 'Charge utile du déclencheur.',
			readonly: true,
			fields: [
				{ name: 'user.email', type: 'string', required: true, description: 'Adresse e-mail.' },
			],
		},
	],
}

function optionsByLabel(options) {
	return new Map(options.map(option => [option.label, option]))
}

test('builtin completions expose signature and documentation', () => {
	const options = optionsByLabel(buildScenarioCompletionOptions(directory))
	const builtin = options.get('str::htmlentities')

	assert.equal(builtin.type, 'function')
	assert.equal(builtin.detail, '(string $value): string')
	assert.equal(builtin.apply, 'str::htmlentities(')
	assert.match(builtin.info, /str::htmlentities\(string \$value\): string/)
	assert.match(builtin.info, /entités HTML nommées/)
})

test('action completions include parameters, effect and return type', () => {
	const options = optionsByLabel(buildScenarioCompletionOptions(directory))
	const action = options.get('ical::listEvents')

	assert.equal(action.type, 'function')
	assert.equal(action.detail, '→ array')
	assert.equal(action.apply, 'ical::listEvents(')
	assert.match(action.info, /ical::listEvents\(url: string, days_max\?: int\): array/)
	assert.match(action.info, /Effet : READ/)
	assert.match(action.info, /- url \(string, requis\) — URL du flux : Adresse du flux\./)
	assert.match(action.info, /- days_max \(int, facultatif\) — Jours après : Horizon\./)
})

test('context variables and their fields are proposed', () => {
	const options = optionsByLabel(buildScenarioCompletionOptions(directory))

	assert.equal(options.get('$principal').type, 'variable')
	assert.equal(options.get('$principal').detail, 'lecture seule')
	assert.match(options.get('$principal').info, /Identifiant du compte/)
	assert.equal(options.get('$principal.id').type, 'property')
	assert.equal(options.get('$input.user.email').detail, 'string')
	assert.match(options.get('$input.user.email').info, /Adresse e-mail/)
})

test('statements keep their documentation and are not duplicated by keywords', () => {
	const options = buildScenarioCompletionOptions(directory)
	const stops = options.filter(option => option.label === 'stop')

	assert.equal(stops.length, 1)
	assert.match(stops[0].info, /stop\(\?string \$message = null\)/)
	assert.match(stops[0].info, /Arrête le scénario avec succès/)
})

test('control keywords are proposed with a description', () => {
	const options = optionsByLabel(buildScenarioCompletionOptions(directory))

	assert.equal(options.get('foreach').type, 'keyword')
	assert.match(options.get('foreach').info, /Parcourt une liste ou une map/)
	assert.equal(options.get('if').type, 'keyword')
})

test('completion source filters from the current token and reuses it', () => {
	const options = buildScenarioCompletionOptions(directory)
	const source = createScenarioCompletionSource(() => options)
	const result = source({
		explicit: false,
		pos: 10,
		matchBefore: () => ({ from: 4, to: 10 }),
	})

	assert.equal(result.from, 4)
	assert.equal(result.options.length, options.length)
	assert.ok(result.validFor.test('str::le'))
})

test('completion source opens on Ctrl-Space without a token', () => {
	const options = buildScenarioCompletionOptions(directory)
	const source = createScenarioCompletionSource(() => options)
	const result = source({
		explicit: true,
		pos: 12,
		matchBefore: () => null,
	})

	assert.deepEqual(result, { from: 12, options })
})

test('completion source stays silent without a token or without options', () => {
	const source = createScenarioCompletionSource(() => [{ label: 'x' }])
	assert.equal(source({ explicit: false, pos: 3, matchBefore: () => null }), null)
	assert.equal(createScenarioCompletionSource(() => [])({ explicit: true, pos: 3, matchBefore: () => null }), null)
})
