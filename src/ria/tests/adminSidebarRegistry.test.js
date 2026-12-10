import test from 'node:test';
import assert from 'node:assert/strict';
import {
    getAdminSidebarSections,
    registerAdminSidebarSection,
} from '../src/application/adminSidebarRegistry.js';

function section(overrides = {}) {
    return {
        id: 'demo',
        label: 'Démo',
        items: [{
            id: 'catalogue',
            label: 'Catalogue',
            href: '/administrator/demo',
        }],
        ...overrides,
    };
}

test('enregistre une section et conserve son ordre', () => {
    registerAdminSidebarSection(section({
        id: 'demo_zeta',
        order: 50,
        defaultOpen: false,
        permission: 'DEMO_VIEW',
        extension: 'plg_demo',
        items: [{
            id: 'catalogue',
            label: 'Catalogue',
            href: '/administrator/demo#/categories',
            icon: 'fa-solid fa-graduation-cap',
            permission: 'plg_demo__VIEW',
            extension: 'plg_demo',
        }],
    }));
    registerAdminSidebarSection(section({ id: 'demo_alpha', label: 'Alpha', order: 10 }));

    const ids = getAdminSidebarSections()
        .filter(item => item.id.startsWith('demo_'))
        .map(item => item.id);

    assert.deepEqual(ids, ['demo_alpha', 'demo_zeta']);

    const zeta = getAdminSidebarSections().find(item => item.id === 'demo_zeta');
    assert.equal(zeta.label, 'Démo');
    assert.equal(zeta.defaultOpen, false);
    assert.equal(zeta.permission, 'DEMO_VIEW');
    assert.equal(zeta.extension, 'plg_demo');
    assert.equal(zeta.items[0].href, '/administrator/demo#/categories');
    assert.equal(zeta.items[0].icon, 'fa-solid fa-graduation-cap');
    assert.equal(zeta.items[0].permission, 'plg_demo__VIEW');
});

test('refuse un identifiant de section réservé ou déjà utilisé', () => {
    assert.throws(
        () => registerAdminSidebarSection(section({ id: 'site' })),
        /réservé au Core/,
    );

    registerAdminSidebarSection(section({ id: 'demo_duplicate' }));
    assert.throws(
        () => registerAdminSidebarSection(section({ id: 'demo_duplicate' })),
        /déjà enregistrée/,
    );
});

test('refuse une section ou une entrée sans libellé', () => {
    assert.throws(
        () => registerAdminSidebarSection(section({ id: 'demo_no_label', label: '   ' })),
        /libellé/,
    );

    assert.throws(
        () => registerAdminSidebarSection(section({
            id: 'demo_item_no_label',
            items: [{ id: 'item', label: '', href: '/administrator/demo' }],
        })),
        /libellé/,
    );
});

test('refuse les URL hors administration ou ambiguës', () => {
    const invalidHrefs = [
        'https://example.test/administrator',
        '//example.test/administrator',
        '/administrator//demo',
        '/administrator/../demo',
        '/administrator/demo\\evil',
        'javascript:alert(1)',
        '/demo',
        '',
    ];

    for (const href of invalidHrefs) {
        assert.throws(
            () => registerAdminSidebarSection(section({
                id: `demo_href_${invalidHrefs.indexOf(href)}`,
                items: [{ id: 'item', label: 'Lien', href }],
            })),
            /URL/,
            `L’URL ${JSON.stringify(href)} doit être refusée.`,
        );
    }
});

test('accepte la racine de l’administration et un fragment interne', () => {
    registerAdminSidebarSection(section({
        id: 'demo_root',
        items: [
            { id: 'root', label: 'Administration', href: '/administrator' },
            { id: 'fragment', label: 'Rubrique', href: '/administrator#/users' },
        ],
    }));

    const registered = getAdminSidebarSections().find(item => item.id === 'demo_root');
    assert.deepEqual(registered.items.map(item => item.href), [
        '/administrator',
        '/administrator#/users',
    ]);
});

test('refuse les entrées dupliquées et les permissions invalides', () => {
    assert.throws(
        () => registerAdminSidebarSection(section({
            id: 'demo_duplicate_item',
            items: [
                { id: 'item', label: 'Un', href: '/administrator/demo' },
                { id: 'item', label: 'Deux', href: '/administrator/demo' },
            ],
        })),
        /dupliqué/,
    );

    assert.throws(
        () => registerAdminSidebarSection(section({
            id: 'demo_bad_permission',
            permission: 'plg_lms__VIEW;drop',
        })),
        /permission/,
    );

    assert.throws(
        () => registerAdminSidebarSection(section({
            id: 'demo_bad_extension',
            extension: '../../evil',
        })),
        /extension/,
    );
});

test('refuse une icône qui n’est pas une classe Font Awesome', () => {
    assert.throws(
        () => registerAdminSidebarSection(section({
            id: 'demo_bad_icon',
            items: [{
                id: 'item',
                label: 'Lien',
                href: '/administrator/demo',
                icon: 'fa-solid fa-gear onclick=alert(1)',
            }],
        })),
        /icône/,
    );
});

test('refuse une section sans entrée', () => {
    assert.throws(
        () => registerAdminSidebarSection(section({ id: 'demo_empty', items: [] })),
        /au moins une entrée/,
    );
});
