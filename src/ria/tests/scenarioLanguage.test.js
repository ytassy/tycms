import test from 'node:test'
import assert from 'node:assert/strict'
import { EditorState } from '@codemirror/state'
import { syntaxTree } from '@codemirror/language'
import { scenarioLanguage } from '../src/components/common/scenarioLanguage.js'

const source = `// commentaire de ligne
function main() {
    /* commentaire
       de bloc */
    $input.user.email;
    foreach ($input.items as $item) {
        if ($item == "x") { return str::length($item); }
    }
    return null;
}`

test('scenario tokenizer parses the whole source without stalling', () => {
    const state = EditorState.create({ doc: source, extensions: [scenarioLanguage] })
    const tree = syntaxTree(state)

    assert.equal(tree.length, source.length)
    assert.ok(tree.topNode)
})
