import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createUi, ucFirst, formatDate } from '../src/application/ui.js';

test('les aides d’interface V1 partagent les actions du store et les fonctions d’affichage', async () => {
    assert.equal(ucFirst('tycms'), 'Tycms');
    assert.equal(ucFirst(''), '');
    assert.equal(formatDate(null), '');

    const calls = [];
    const store = {
        showModaleWait: () => calls.push('wait'),
        askYesNo: async (text) => {
            calls.push(text);
            return true;
        },
    };
    const application = {
        api: { id: 'api' },
        acl: { id: 'acl' },
        conf: { id: 'conf' },
        tools: { id: 'tools' },
        pubsub: { id: 'pubsub' },
        stores: { useAppStore: () => {} },
        bindStore(definition) {
            assert.equal(definition, application.stores.useAppStore);
            return store;
        },
    };

    const ui = createUi(application);
    assert.equal(ui.api, application.api);
    assert.equal(ui.acl, application.acl);
    assert.equal(ui.conf, application.conf);
    await ui.askYesNoAsync('Supprimer ce cours ?');
    ui.showModaleWait();
    assert.deepEqual(calls, ['Supprimer ce cours ?', 'wait']);
});
