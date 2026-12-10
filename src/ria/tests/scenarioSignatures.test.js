import test from 'node:test'
import assert from 'node:assert/strict'
import { buildScenarioSignatures } from '../src/components/administrator/automation/scenarioSignatures.js'
import { findScenarioCall } from '../src/components/common/scenarioCallContext.js'
import { EditorState } from '@codemirror/state'
import { scenarioLanguage } from '../src/components/common/scenarioLanguage.js'
import { createScenarioSignatureHelp } from '../src/components/common/scenarioSignatureHelp.js'

const actions = [
	{
		id: 'core::createGroup',
		description: 'Crée un groupe dans un Space.',
		return_type: 'array',
		effect: 'write',
		parameters: [
			{ name: 'spaceId', type: 'int', required: true, label: 'Space', description: 'Space du groupe.' },
			{ name: 'name', type: 'string', required: true, label: 'Nom', description: 'Nom du groupe.' },
			{ name: 'description', type: 'string', required: false, label: 'Description', description: 'Description facultative.' },
			{ name: 'parentId', type: 'int', required: false, label: 'Groupe parent', description: '0 pour un groupe racine.' },
			{ name: 'roleIds', type: 'array', required: false, label: 'Rôles', description: 'Identifiants des rôles.' },
		],
	},
]

const builtins = [
	{
		id: 'str::substr',
		signature: 'str::substr(string $value, int $start, ?int $length = null): string',
		description: 'Extrait une portion de chaîne.',
	},
]

const statements = [
	{ id: 'stop', signature: 'stop(?string $message = null)', description: 'Arrête le scénario avec succès.' },
]

test('action signatures keep parameters and their documentation', () => {
	const signatures = buildScenarioSignatures({ actions, builtins, statements })
	const entry = signatures.get('core::createGroup')

	assert.ok(signatures instanceof Map)
	assert.equal(entry.parameters.length, 5)
	assert.equal(entry.parameters[0].name, 'spaceId')
	assert.equal(entry.parameters[0].required, true)
	assert.equal(entry.parameters[0].description, 'Space du groupe.')
	assert.equal(entry.parameters[2].required, false)
	assert.match(entry.signature, /^core::createGroup\(spaceId: int, name: string, description\?: string/)
	assert.equal(entry.effect, 'write')
})

test('builtin and statement signatures are parsed into parameters', () => {
	const signatures = buildScenarioSignatures({ actions, builtins, statements })
	const builtin = signatures.get('str::substr')

	assert.deepEqual(
		builtin.parameters.map(parameter => [parameter.name, parameter.type, parameter.required]),
		[
			['value', 'string', true],
			['start', 'int', true],
			['length', 'int', false],
		],
	)

	const statement = signatures.get('stop')
	assert.equal(statement.parameters[0].name, 'message')
	assert.equal(statement.parameters[0].required, false)
})

test('call context finds the function and the current argument', () => {
	assert.deepEqual(findScenarioCall('core::createGroup(', 18), {
		id: 'core::createGroup',
		open: 17,
		argumentIndex: 0,
	})

	assert.equal(findScenarioCall('core::createGroup(1, "x", ', 27).argumentIndex, 2)
	assert.equal(findScenarioCall('core :: createGroup(', 20).id, 'core::createGroup')
})

test('nested calls select the innermost call', () => {
	const outer = 'core::createGroup(1, str::length("x"), '
	assert.deepEqual(findScenarioCall(outer, outer.length), {
		id: 'core::createGroup',
		open: 17,
		argumentIndex: 2,
	})

	const inner = 'core::createGroup(1, str::length("x"'
	assert.deepEqual(findScenarioCall(inner, inner.length), {
		id: 'str::length',
		open: 32,
		argumentIndex: 0,
	})
})

test('commas inside strings, lists and maps are not argument separators', () => {
	const withString = 'core::createGroup(1, "a,b)", '
	assert.equal(findScenarioCall(withString, withString.length).argumentIndex, 2)

	const withList = 'core::createGroup(1, [1, 2], '
	assert.equal(findScenarioCall(withList, withList.length).argumentIndex, 2)

	const withMap = 'core::createGroup(1, ["a" => 1, "b" => 2], '
	assert.equal(findScenarioCall(withMap, withMap.length).argumentIndex, 2)
})

test('call context ignores comments, strings and closed calls', () => {
	assert.equal(findScenarioCall('// core::createGroup(', 21), null)
	assert.equal(findScenarioCall('"core::createGroup("', 20), null)
	assert.equal(findScenarioCall('if (', 4), null)
	assert.equal(findScenarioCall('core::createGroup(1)', 20), null)
	assert.equal(findScenarioCall('function main() {', 17), null)
})


test('signature field locates the current call and parameter', () => {
	const signatures = buildScenarioSignatures({ actions, builtins, statements })
	const [field] = createScenarioSignatureHelp(() => signatures)
	const doc = 'core::createGroup(1, '
	const state = EditorState.create({
		doc,
		selection: { anchor: doc.length },
		extensions: [scenarioLanguage, field],
	})
	const value = state.field(field)

	assert.equal(value.id, 'core::createGroup')
	assert.equal(value.argumentIndex, 1)
	assert.equal(value.entry.parameters[1].name, 'name')
})
