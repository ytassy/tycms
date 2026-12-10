import test from 'node:test'
import assert from 'node:assert/strict'
import {
    getAdminPage,
    getAdminPages,
    getAdminPageSections,
    registerAdminPage,
} from '../src/application/adminPageRegistry.js'

function page(overrides = {}) {
    const id = overrides.id ?? 'demo.catalogue'
    return {
        id,
        label: 'Catalogue',
        route: `/demo/${id.replace(/[^a-z0-9]+/gi, '-')}`,
        component: { name: 'DemoCatalogue' },
        section: {
            id: 'demo',
            label: 'Démo',
            order: 30,
            extension: 'plg_demo',
        },
        extension: 'plg_demo',
        ...overrides,
    }
}

test('enregistre une page, sa route et sa section', () => {
    registerAdminPage(page({
        id: 'demo_zeta.catalogue',
        route: '/demo/catalogue',
        icon: 'fa-solid fa-graduation-cap',
        order: 20,
        permission: 'plg_demo__VIEW',
        props: { section: 'categories' },
    }));

    const registered = getAdminPage('demo_zeta.catalogue');
    assert.equal(registered.label, 'Catalogue');
    assert.equal(registered.route, '/demo/catalogue');
    assert.equal(registered.routeName, 'admin-ext-demo_zeta-catalogue');
    assert.equal(registered.permission, 'plg_demo__VIEW');
    assert.deepEqual(registered.props, { section: 'categories' });
    assert.equal(registered.section.label, 'Démo');
    assert.equal(registered.hidden, false);

    const section = getAdminPageSections().find(item => item.id === 'demo');
    assert.ok(section);
    assert.ok(section.items.some(item => item.id === 'demo_zeta.catalogue'));
});

test('masque une page interne mais conserve sa route', () => {
    registerAdminPage(page({
        id: 'demo_hidden.editor',
        route: '/demo/editor/:itemId(\\d+)',
        hidden: true,
    }));

    assert.ok(getAdminPage('demo_hidden.editor'));
    assert.ok(getAdminPages().some(item => item.id === 'demo_hidden.editor'));
    assert.ok(!getAdminPageSections().some(section =>
        section.items.some(item => item.id === 'demo_hidden.editor')));
});

test('refuse les doublons d’identifiant et de route', () => {
    registerAdminPage(page({ id: 'demo_duplicate.one', route: '/demo/duplicate' }));
    assert.throws(() => registerAdminPage(page({ id: 'demo_duplicate.one', route: '/demo/other' })), /déjà enregistrée/);
    assert.throws(() => registerAdminPage(page({ id: 'demo_duplicate.two', route: '/demo/duplicate' })), /route/);
});

test('refuse une page sans composant ou avec une route invalide', () => {
    assert.throws(() => registerAdminPage(page({ id: 'demo_no_component', component: null })), /composant/);
    assert.throws(() => registerAdminPage(page({ id: 'demo_bad_route', route: 'https://example.test' })), /route/);
    assert.throws(() => registerAdminPage(page({ id: 'demo_bad_route_2', route: '/demo/../admin' })), /route/);
    assert.throws(() => registerAdminPage(page({ id: 'demo_bad_route_3', route: '/demo/other#fragment' })), /route/);
});

test('refuse les sections réservées ou incohérentes', () => {
    assert.throws(() => registerAdminPage(page({
        id: 'demo_reserved',
        section: { id: 'site', label: 'Site' },
    })), /réservée/);

    assert.throws(() => registerAdminPage(page({
        id: 'demo_bad_section',
        section: { id: 'demo', label: 'Autre libellé' },
    })), /différentes/);
});

test('refuse les identifiants et permissions invalides', () => {
    assert.throws(() => registerAdminPage(page({ id: 'Demo.Invalid' })), /identifiant/);
    assert.throws(() => registerAdminPage(page({ id: 'demo_bad_permission', permission: 'plg_demo__VIEW;drop' })), /permission/);
    assert.throws(() => registerAdminPage(page({ id: 'demo_bad_icon', icon: 'fa-solid onclick=alert(1)' })), /icône/);
});
