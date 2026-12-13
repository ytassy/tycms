// Contrôle des licences des dépendances livrées. À exécuter avant publication :
//   node src/tools/check-licenses.mjs
// Le drapeau --allow-known tolère le blocage TinyMCE déjà identifié, sans masquer
// l'arrivée d'une nouvelle dépendance GPL/AGPL ou sans licence.
import { readFileSync } from 'node:fs';
import { access, readdir } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { readCoreAssets } from './core-assets.mjs';
import { fileURLToPath } from 'node:url';

const tools = dirname(fileURLToPath(import.meta.url));
const source = resolve(tools, '..');
const root = resolve(source, '..');
const allowKnown = process.argv.includes('--allow-known');

const allowed = new Set([
    'MIT', 'ISC', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', '0BSD',
    'Unlicense', 'CC0-1.0', 'Zlib', 'OFL-1.1', 'CC-BY-4.0', 'LGPL-2.1-only',
]);

// Blocages déjà connus : le build peut passer avec --allow-known ; la CI doit
// finir par tourner sans ce drapeau.
// Quelques paquets publient leur licence dans un fichier sans champ SPDX ;
// la valeur a été vérifiée dans le paquet installé.
const licenseOverrides = new Map([
    ['khroma', 'MIT'],
]);

const knownBlockers = new Map([
    ['tinymce', 'GPL-2.0-or-later — licence commerciale ou remplacement à décider'],
]);

function expressionAllowed(expression) {
    if (!expression) return false;
    const branches = String(expression)
        .replace(/[()]/g, '')
        .split(/\s+OR\s+/i)
        .map((item) => item.trim());
    return branches.some((branch) => allowed.has(branch));
}

function remember(map, name, license) {
    if (map.has(name)) return;
    map.set(name, license);
}

function composerProduction() {
    const lock = JSON.parse(readFileSync(join(source, 'releases/vdev/composer.lock')));
    const packages = new Map();
    for (const entry of lock.packages ?? []) {
        for (const license of entry.license ?? []) {
            remember(packages, entry.name, license);
        }
    }
    return packages;
}

function resolveDependency(packagesMap, fromKey, name) {
    let base = fromKey;
    while (true) {
        const candidate = `${base === '' ? '' : `${base}/`}node_modules/${name}`;
        if (packagesMap[candidate] !== undefined) return candidate;
        if (base === '') return null;

        const marker = base.lastIndexOf('/node_modules/');
        base = marker === -1 ? '' : base.slice(0, marker);
    }
}

function npmProduction(lockPath, roots) {
    const packages = JSON.parse(readFileSync(lockPath)).packages ?? {};
    const selected = new Map();
    const queue = roots.map((name) => ['', name]);

    while (queue.length > 0) {
        const [fromKey, name] = queue.pop();
        if (name.startsWith('@types/')) continue;

        const key = resolveDependency(packages, fromKey, name);
        if (key === null || selected.has(key)) continue;

        const entry = packages[key];
        selected.set(key, entry);
        for (const child of Object.keys({ ...(entry.dependencies ?? {}), ...(entry.optionalDependencies ?? {}) })) {
            queue.push([key, child]);
        }
    }

    const licenses = new Map();
    for (const [key, entry] of selected) {
        const name = key.slice(key.lastIndexOf('node_modules/') + 'node_modules/'.length);
        remember(licenses, name, licenseOverrides.get(name) ?? entry.license ?? 'UNKNOWN');
    }
    return licenses;
}


async function staticChecks() {
    const coreAssets = readCoreAssets();
    const assets = dirname(coreAssets.directory);
    const required = [
        join(coreAssets.directory, 'videojs/LICENSE-videojs.txt'),
        join(assets, 'tpl_main/fa/LICENSE-fontawesome.txt'),
        join(coreAssets.directory, 'mermaid/LICENSES.txt'),
    ];
    const problems = [];
    for (const path of required) {
        try {
            await access(path);
        } catch {
            problems.push(`fichier de licence absent : ${path}`);
        }
    }

    const fonts = await readdir(join(source, 'public/assets/fonts'), { withFileTypes: true }).catch(() => []);
    for (const family of fonts.filter((entry) => entry.isDirectory() && !entry.name.startsWith('.')).map((entry) => entry.name)) {
        const installs = await readdir(join(source, 'public/assets/fonts', family), { withFileTypes: true }).catch(() => []);
        let found = false;
        for (const install of installs) {
            if (!install.isDirectory()) continue;
            try {
                await access(join(source, 'public/assets/fonts', family, install.name, 'OFL.txt'));
                found = true;
            } catch {
                // Une famille peut contenir plusieurs révisions ; une seule suffit.
            }
        }
        if (!found) problems.push(`OFL.txt absent pour la police ${family}`);
    }

    const updater = await readdir(join(source, 'public/assets_updater/vendor')).catch(() => []);
    if (!updater.some((name) => name.startsWith('LICENSE-'))) {
        problems.push('licences absentes dans public/assets_updater/vendor');
    }

    return problems;
}

function report(label, licenses) {
    const issues = [];
    const known = [];
    for (const [name, license] of [...licenses].sort((a, b) => a[0].localeCompare(b[0]))) {
        if (expressionAllowed(license)) continue;
        if (knownBlockers.has(name)) {
            known.push(`${label}: ${name} — ${license} (${knownBlockers.get(name)})`);
        } else {
            issues.push(`${label}: ${name} — ${license}`);
        }
    }
    return { issues, known };
}

const composer = composerProduction();
const ria = npmProduction(join(source, 'ria/package-lock.json'), Object.keys(
    JSON.parse(readFileSync(join(source, 'ria/package-lock.json'))).packages['']?.dependencies ?? {},
));

// elkjs est exclu du bundle Mermaid (voir src/tools/mermaid/build.mjs) ; il reste
// dans le verrou comme dépendance de build et ne doit pas être signalé.
const mermaid = npmProduction(join(source, 'tools/mermaid/package-lock.json'), ['mermaid', 'svg2roughjs']);
mermaid.delete('elkjs');

const results = [
    report('Composer', composer),
    report('ria', ria),
    report('mermaid', mermaid),
];

const issues = results.flatMap((result) => result.issues);
const known = results.flatMap((result) => result.known);
const staticProblems = await staticChecks();

console.log(`Licences contrôlées : ${composer.size + ria.size + mermaid.size} paquets.`);
for (const blocker of known) {
    console.log(`BLOQUANT CONNU : ${blocker}`);
}
for (const problem of staticProblems) {
    console.log(`ERREUR : ${problem}`);
}
for (const issue of issues) {
    console.log(`ERREUR : licence non autorisée — ${issue}`);
}

if (issues.length > 0 || staticProblems.length > 0) {
    process.exitCode = 1;
} else if (known.length > 0 && !allowKnown) {
    console.log('Échec : blocage connu présent. Utiliser --allow-known pour un build temporaire.');
    process.exitCode = 1;
} else {
    console.log('Contrôle des licences terminé.');
}
