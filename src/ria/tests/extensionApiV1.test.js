import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const source = (name) => readFileSync(resolve(dirname(fileURLToPath(import.meta.url)), '../src', name), 'utf8');

test('l’entrée V1 expose la surface publique versionnée sans alias de transition', () => {
    const v1 = source('extension-api-v1.js');
    assert.equal(existsSync(resolve(dirname(fileURLToPath(import.meta.url)), '../src/extension-api.js')), false);
    for (const name of [
        'useApplication',
        'useUi',
        'ucFirst',
        'formatDate',
        'utcToLocal',
        'registerRiaPage',
        'registerAdminPage',
        'registerAdminSidebarSection',
        'registerExtensionStore',
        'registerExtensionConfigView',
        'registerPageForm',
        'registerPageCanvas',
        'registerFormFieldComponent',
        'registerPublicPageComponent',
        'registerUserFormQuestionComponents',
        'resolveUserFormQuestionComponent',
        'registerUserFormRuntimeComponent',
        'resolveUserFormRuntimeComponent',
        'Modal',
        'DataTable',
        'FormRenderer',
        'RichTextEditor',
        'Spinner',
        'DropdownList',
    ]) {
        assert.match(v1, new RegExp(`export[^;]*\\b${name}\\b`, 's'));
    }
});
