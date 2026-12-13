// Génère les avis de licence des dépendances npm effectivement embarquées par Vite.
// Le fichier est écrit dans le répertoire public versionné des assets Core, à côté
// des bundles, pour être livré avec eux sans dépendre de node_modules chez le client.
import { access, readFile, writeFile, readdir } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { readCoreAssets } from '../../tools/core-assets.mjs';

const scripts = dirname(fileURLToPath(import.meta.url));
const project = resolve(scripts, '..');
// Sans node_modules, les textes de licence manqueraient : refuser plutôt que
// produire un avis incomplet.
try {
    await access(join(project, 'node_modules'));
} catch {
    throw new Error('node_modules absent : lancer npm ci avant de générer les avis de licence.');
}

const lock = JSON.parse(await readFile(join(project, 'package-lock.json'), 'utf8'));
const packages = lock.packages ?? {};

/** Résoudre une dépendance comme Node : dossier local, puis remontée vers la racine. */
function resolveDependency(fromKey, name) {
    let base = fromKey;
    while (true) {
        const candidate = `${base === '' ? '' : `${base}/`}node_modules/${name}`;
        if (packages[candidate] !== undefined) return candidate;
        if (base === '') return null;

        const marker = base.lastIndexOf('/node_modules/');
        base = marker === -1 ? '' : base.slice(0, marker);
    }
}

/** Fermeture des dépendances de production, hors paquets de types sans code. */
function productionClosure() {
    const selected = new Map();
    const queue = [];
    for (const name of Object.keys(packages['']?.dependencies ?? {})) {
        queue.push(['', name]);
    }

    while (queue.length > 0) {
        const [fromKey, name] = queue.pop();
        if (name.startsWith('@types/')) continue;

        const key = resolveDependency(fromKey, name);
        if (key === null || selected.has(key)) continue;

        const entry = packages[key];
        selected.set(key, entry);

        for (const child of Object.keys({ ...(entry.dependencies ?? {}), ...(entry.optionalDependencies ?? {}) })) {
            queue.push([key, child]);
        }
    }

    return selected;
}

const licensePattern = /^(licen[cs]e|copying|copyright|notice|ofl)(\..*)?$/i;

async function licenceDocuments(key) {
    const directory = join(project, key);
    let names;
    try {
        names = await readdir(directory);
    } catch {
        return { files: [], manifest: null };
    }

    let manifest = null;
    try {
        manifest = JSON.parse(await readFile(join(directory, 'package.json'), 'utf8'));
    } catch {
        manifest = null;
    }

    const files = [];
    for (const name of names.filter((item) => licensePattern.test(item)).sort()) {
        try {
            const text = (await readFile(join(directory, name), 'utf8'))
                .replace(/\r\n?/g, '\n')
                .replace(/[ \t]+$/gm, '')
                .trim();
            if (text !== '') files.push({ name, text });
        } catch {
            // Un fichier binaire (image, police) ne doit pas interrompre la génération.
        }
    }

    return { files, manifest };
}

function packageName(key, manifest) {
    if (manifest?.name) return manifest.name;
    const marker = 'node_modules/';
    const index = key.lastIndexOf(marker);
    return index === -1 ? key : key.slice(index + marker.length);
}

const closure = productionClosure();
const entries = [];
for (const [key, entry] of closure) {
    const { files, manifest } = await licenceDocuments(key);
    const name = packageName(key, manifest);
    if (name.startsWith('@types/')) continue;

    entries.push({
        name,
        version: manifest?.version ?? entry.version ?? '',
        license: manifest?.license ?? entry.license ?? 'licence non déclarée',
        source: manifest?.repository?.url ?? manifest?.homepage ?? 'source non déclarée',
        files,
    });
}

entries.sort((a, b) => a.name.localeCompare(b.name) || a.version.localeCompare(b.version));

const header = [
    'THIRD-PARTY NOTICES — bundles TyCMS (ria)',
    '',
    'Ce fichier est généré par src/ria/scripts/generate-notices.mjs à partir de',
    'package-lock.json et des fichiers de licence présents dans node_modules.',
    'Il couvre la fermeture des dépendances de production embarquées par Vite.',
    'Les paquets @types, sans code exécutable, sont exclus.',
    '',
].join('\n');

const sections = entries.map((entry) => {
    const heading = [
        '================================================================================',
        `${entry.name} ${entry.version} — ${entry.license}`,
        '================================================================================',
    ].join('\n');

    if (entry.files.length === 0) {
        return `${heading}\nAucun fichier LICENSE/NOTICE dans le paquet installé.\nSource : ${entry.source}\n`;
    }

    const files = entry.files.map((file) => `--- ${file.name} ---\n${file.text}`).join('\n\n');
    return `${heading}\n${files}\n`;
});

const output = resolve(readCoreAssets().directory, 'THIRD-PARTY-NOTICES.txt');
await writeFile(output, `${header}${sections.join('\n')}`);
console.log(`Avis de licence écrits : ${output} (${entries.length} paquets)`);
