import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { dirname, isAbsolute, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const testsDirectory = dirname(fileURLToPath(import.meta.url));
const extensionsDirectory = resolve(testsDirectory, '../../extensions');
const forbiddenGlobals = [
    'app',
    'api',
    'acl',
    'conf',
    'tools',
    'pubsub',
    'stores',
    'global_vue_comp_async_options',
    'askYesNo',
    'askYesNoAsync',
    'askInput',
    'setNextApiUi',
    '$ucFirst',
    '$date',
    'utcToLocal',
    'showModaleWait',
    'hideModaleWait',
    'showModaleSuccess',
    'hideModaleSuccess',
    'showModaleInfo',
    'showModaleConfirm',
    'showModaleWarning',
    'showModaleError',
    'showModaleDanger',
    'showModaleException',
    'hideModaleMessage',
    'showModaleQuestionYesNo',
    'showModaleQuestion',
    'hideModaleQuestion',
];
const forbiddenGlobalPattern = new RegExp(
    `\\bthis\\.(${forbiddenGlobals.map(name => name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})\\b`,
    'g',
);

test('les frontends d’extension respectent l’entrée publique V1 et leurs frontières', () => {
    const violations = [];

    for (const frontend of extensionFrontends()) {
        for (const file of sourceFiles(resolve(frontend, 'src'))) {
            const script = isVue(file) ? vueScripts(readFileSync(file, 'utf8')) : readFileSync(file, 'utf8');

            for (const specifier of imports(script)) {
                if (specifier.startsWith('@tycms/') && specifier !== '@tycms/api/v1') {
                    violations.push(relative(testsDirectory, file) + ' importe ' + specifier);
                }

                if (specifier.startsWith('.') || specifier.startsWith('/') || specifier.startsWith('file:')) {
                    const target = specifier.startsWith('.')
                        ? resolve(dirname(file), specifier)
                        : resolve(frontend, specifier.replace(/^file:/, ''));
                    if (!inside(frontend, target)) {
                        violations.push(relative(testsDirectory, file) + ' sort du frontend par ' + specifier);
                    }
                }
            }
        }
    }

    assert.ok(
        extensionFrontends().length > 0,
        'Aucun frontend d’extension accessible : vérifier le montage de src/extensions dans le conteneur Node.',
    );
    assert.deepEqual(violations, []);
});

test('les frontends d’extension n’utilisent pas les propriétés implicites du mixin Core', () => {
    const violations = [];

    for (const frontend of extensionFrontends()) {
        for (const file of sourceFiles(resolve(frontend, 'src'))) {
            const script = isVue(file) ? vueScripts(readFileSync(file, 'utf8')) : readFileSync(file, 'utf8');
            for (const match of script.matchAll(forbiddenGlobalPattern)) {
                violations.push(relative(testsDirectory, file) + ' utilise this.' + match[1]);
            }
        }
    }

    assert.deepEqual(violations, []);
});

function extensionFrontends() {
    return ['plugins', 'modules', 'templates'].flatMap(directory => {
        const root = resolve(extensionsDirectory, directory);
        if (!existsSync(root)) return [];

        return readdirSync(root, { withFileTypes: true })
            .filter(entry => entry.isDirectory())
            .map(entry => resolve(root, entry.name, 'frontend'))
            .filter(frontend => existsSync(resolve(frontend, 'src')));
    });
}

function sourceFiles(directory) {
    return readdirSync(directory, { withFileTypes: true }).flatMap(entry => {
        const path = resolve(directory, entry.name);
        if (entry.isDirectory()) return sourceFiles(path);
        return ['.js', '.vue'].includes(entry.name.slice(entry.name.lastIndexOf('.'))) ? [path] : [];
    });
}

function vueScripts(contents) {
    return [...contents.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)]
        .map(match => match[1])
        .join('\n');
}

function imports(script) {
    const specifiers = new Set();
    for (const pattern of [
        /\bfrom\s*['"]([^'"]+)['"]/g,
        /\bimport\s*['"]([^'"]+)['"]/g,
        /\bimport\s*\(\s*['"]([^'"]+)['"]\s*\)/g,
    ]) {
        for (const match of script.matchAll(pattern)) {
            specifiers.add(match[1]);
        }
    }

    return [...specifiers];
}

function inside(root, target) {
    const path = relative(root, target);
    return path === '' || (!path.startsWith('..' + sep) && path !== '..' && !isAbsolute(path));
}

function isVue(file) {
    return file.endsWith('.vue');
}
