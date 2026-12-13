import { build } from 'esbuild';
import { readFile, writeFile, rm, readdir } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { readCoreAssets } from '../core-assets.mjs';

const root = dirname(fileURLToPath(import.meta.url));
const output = resolve(readCoreAssets().directory, 'mermaid');

// Le layout ELK est exclu du produit : son code est sous EPL-2.0. Mermaid
// prévoit ce cas pour son « tiny build » : sans le loader ELK enregistré,
// getRegisteredLayoutAlgorithm retombe sur dagre pour les diagrammes qui
// demandent un layout ELK. On retire donc uniquement l'enregistrement du
// loader ; le reste de Mermaid et les autres layouts restent disponibles.
const excludeElk = {
    name: 'exclude-elk-layout',
    setup(build) {
        build.onLoad({ filter: /mermaid[\\/]dist[\\/]chunks[\\/].+\.mjs$/ }, async (args) => {
            const source = await readFile(args.path, 'utf8');
            if (!source.includes('elkLayoutLoaders()')) return null;

            const contents = source.replace(/\s*\.\.\.elkLayoutLoaders\(\),?/g, '');
            return { contents, loader: 'js' };
        });
    },
};

const common = {
    absWorkingDir: root,
    bundle: true,
    format: 'esm',
    splitting: true,
    target: 'es2024',
    minify: true,
    legalComments: 'external',
    metafile: true,
    plugins: [excludeElk],
};

// Seuls les bundles tiers sont remplacés ; runtime.mjs et preview.mjs restent des sources versionnées.
await rm(resolve(output, 'lib'), { recursive: true, force: true });
const mermaidBuild = await build({
    ...common,
    entryPoints: ['mermaid-entry.mjs'],
    outdir: resolve(output, 'lib'),
    outExtension: { '.js': '.mjs' },
    entryNames: 'mermaid',
    chunkNames: 'chunks/[name]-[hash]',
});
const sketchBuild = await build({
    ...common,
    splitting: false,
    entryPoints: ['svg2roughjs-entry.mjs'],
    outfile: resolve(output, 'svg2roughjs.mjs'),
});

// esbuild peut laisser un chunk ELK orphelin malgré la suppression du loader.
// Le retirer uniquement s'il n'est référencé par aucun autre module ; sinon le
// build échoue plutôt que de livrer du code EPL-2.0 par accident.
const chunksDirectory = resolve(output, 'lib/chunks');
const chunkFiles = (await readdir(chunksDirectory)).filter((name) => name.endsWith('.mjs'));
const chunkContents = new Map();
for (const name of chunkFiles) {
    chunkContents.set(name, await readFile(join(chunksDirectory, name), 'utf8'));
}
for (const name of chunkFiles.filter((name) => name.startsWith('elk-'))) {
    const referenced = [...chunkContents].some(([other, contents]) => other !== name && contents.includes(name));
    if (referenced) {
        throw new Error(`Chunk ELK encore référencé, build interrompu : ${name}`);
    }
    await rm(join(chunksDirectory, name));
    const legal = `${name}.LEGAL.txt`;
    await rm(join(chunksDirectory, legal), { force: true });
}

/** Racine du paquet npm réellement lu par esbuild, y compris les versions imbriquées. */
function packageRoot(inputPath) {
    const marker = 'node_modules/';
    const index = inputPath.lastIndexOf(marker);
    if (index === -1) return null;

    const tail = inputPath.slice(index + marker.length).split('/');
    if (tail.length === 0) return null;

    const name = tail[0].startsWith('@') ? `${tail[0]}/${tail[1] ?? ''}` : tail[0];
    if (name === '' || name.startsWith('@types/')) return null;
    // Le chunk ELK est supprimé juste après le build ; ne pas reproduire sa licence.
    if (name === 'elkjs') return null;

    return {
        directory: `${inputPath.slice(0, index)}${marker}${name}`,
        name,
    };
}

/** Liste triée des paquets dont au moins un fichier entre dans le bundle. */
function bundledPackages(metafiles) {
    const found = new Map();
    for (const metafile of metafiles) {
        for (const input of Object.keys(metafile.inputs ?? {})) {
            const entry = packageRoot(input);
            if (entry !== null) found.set(entry.directory, entry.name);
        }
    }
    return [...found.entries()].sort((a, b) => a[1].localeCompare(b[1]));
}

const licenseFilePattern = /^(licen[cs]e|copying|copyright|notice|ofl)(\..*)?$/i;

async function licenseFiles(directory) {
    const names = await readdir(directory);
    const candidates = names.filter((name) => licenseFilePattern.test(name)).sort();
    const contents = [];
    for (const name of candidates) {
        const text = (await readFile(join(directory, name), 'utf8'))
            .replace(/\r\n?/g, '\n')
            .replace(/[ \t]+$/gm, '')
            .trim();
        if (text !== '') contents.push(`--- ${name} ---\n${text}`);
    }
    return contents;
}

const header = [
    'THIRD-PARTY NOTICES — bundle Mermaid',
    '',
    'Ce fichier est généré par src/tools/mermaid/build.mjs à partir du metafile',
    'esbuild : il couvre les paquets dont le code entre réellement dans les bundles',
    'lib/mermaid.mjs, lib/svg2roughjs.mjs et leurs chunks.',
    '',
    'Le layout ELK (elkjs, EPL-2.0 OR GPL-3.0-or-later) est volontairement exclu',
    'de ce build : aucun code ELK n\'est livré. Les diagrammes qui demandent ce',
    'layout retombent sur dagre, comme le prévoit le « tiny build » de Mermaid.',
    '',
    'Chaque section reproduit les fichiers de licence et d\'avis du paquet installé.',
    '',
].join('\n');

const sections = [];
for (const [directory, name] of bundledPackages([mermaidBuild.metafile, sketchBuild.metafile])) {
    const manifest = JSON.parse(await readFile(join(root, directory, 'package.json'), 'utf8'));
    const heading = [
        '================================================================================',
        `${manifest.name ?? name} ${manifest.version ?? ''} — ${manifest.license ?? 'licence non déclarée'}`,
        '================================================================================',
    ].join('\n');

    let files;
    try {
        files = await licenseFiles(join(root, directory));
    } catch {
        files = [];
    }

    if (files.length === 0) {
        const source = manifest.repository?.url ?? manifest.homepage ?? 'source non déclarée';
        sections.push(`${heading}\nAucun fichier LICENSE/NOTICE dans le paquet installé.\nSource : ${source}\n`);
        continue;
    }

    sections.push(`${heading}\n${files.join('\n\n')}\n`);
}

await writeFile(resolve(output, 'LICENSES.txt'), `${header}${sections.join('\n')}`);
