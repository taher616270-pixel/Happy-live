// Builds the admin panel bundles listed in assets.json into public/build/panel.
//
//   cd tools/panel-assets && npm install && npm run build
//
// The output is committed (the production image has no node), so
// tests/Feature/Admin/PanelAssetsBundleTest.php compares every source file's
// sha256 with manifest.json and fails when a source changed without a rebuild.
// Deterministic on purpose: no timestamps, content-hash file names.
import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join, posix, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { transform, version as esbuildVersion } from 'esbuild';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '..', '..');
const config = JSON.parse(readFileSync(join(here, 'assets.json'), 'utf8'));
const outDir = join(root, config.outDir);

const sha = (data) => createHash('sha256').update(data).digest('hex');
const toPosix = (p) => p.split(sep).join('/');

const alreadyMinified = (path) => /\.min\.(js|css)$/.test(path);

// url(...) in a stylesheet is relative to that stylesheet; once its text lives
// in another directory the reference has to be re-based.
function rebaseCssUrls(css, srcPath) {
    const srcDir = dirname(join(root, srcPath));
    return css.replace(/url\(\s*(['"]?)([^'")]+)\1\s*\)/g, (whole, quote, url) => {
        if (/^(data:|https?:|\/\/|\/|#)/i.test(url)) return whole;
        const cut = url.search(/[?#]/);
        const file = cut === -1 ? url : url.slice(0, cut);
        const suffix = cut === -1 ? '' : url.slice(cut);
        const target = resolve(srcDir, file);
        const rebased = toPosix(relative(outDir, target));
        return `url(${quote}${rebased}${suffix}${quote})`;
    });
}

// Files pulled in through @import are inlined (a bundle must not make the browser fetch more
// files); every one is recorded so the staleness test can hash it too. Each file's own url()s are
// re-based before its imports are spliced in, because an imported file is re-based relative to
// itself and must not be touched again.
async function buildCss(srcPath, text, imports) {
    let css = text.replace(/^﻿/, '').replace(/@charset\s+["'][^"']*["']\s*;/gi, '');
    css = css.replace(/\/\*[\s\S]*?\*\//g, '');

    const importRe = /@import\s+(?:url\(\s*)?(['"]?)([^'")\s;]+)\1\s*\)?\s*([^;]*);/g;
    const inlined = [];
    for (const m of [...css.matchAll(importRe)]) {
        const [whole, , url, media] = m;
        if (/^(https?:)?\/\//i.test(url)) throw new Error(`${srcPath}: remote @import ${url} cannot be bundled`);
        const target = toPosix(relative(root, resolve(dirname(join(root, srcPath)), url)));
        const targetText = readFileSync(join(root, target), 'utf8').replaceAll('\r\n', '\n');
        imports[target] = sha(targetText);
        const inner = await buildCss(target, targetText, imports);
        css = css.replace(whole, `@__import_${inlined.length}__;`);
        inlined.push(media.trim() ? `@media ${media.trim()}{${inner}}` : inner);
    }

    if (!alreadyMinified(srcPath)) {
        css = (await transform(css, { loader: 'css', minify: true, legalComments: 'none' })).code;
    }
    css = rebaseCssUrls(css, srcPath);

    inlined.forEach((inner, i) => {
        const token = `@__import_${i}__;`;
        if (!css.includes(token)) throw new Error(`${srcPath}: the minifier dropped an @import placeholder`);
        css = css.replace(token, () => inner);
    });
    return css.trim();
}

async function buildJs(srcPath, text) {
    let js = text.replace(/^﻿/, '').replace(/^\s*\/\/[#@]\s*sourceMappingURL=.*$/gm, '');
    if (!alreadyMinified(srcPath)) {
        js = (await transform(js, { loader: 'js', minify: true, legalComments: 'none' })).code;
    }
    return js.trim();
}

const manifest = { esbuild: esbuildVersion, bundles: {} };
mkdirSync(outDir, { recursive: true });

for (const [name, def] of Object.entries(config.bundles)) {
    const parts = [];
    const sources = {};
    const imports = {};
    for (const source of def.sources) {
        const { path: srcPath, media } = typeof source === 'string' ? { path: source } : source;
        // LF-normalised: a Windows checkout (core.autocrlf) must hash like the repo and Linux do.
        const text = readFileSync(join(root, srcPath), 'utf8').replaceAll('\r\n', '\n');
        sources[srcPath] = sha(text);
        if (def.type === 'css') {
            const css = await buildCss(srcPath, text, imports);
            parts.push(media ? `@media ${media}{${css}}` : css);
        } else {
            parts.push(await buildJs(srcPath, text));
        }
    }
    const body = def.type === 'css' ? parts.join('\n') + '\n' : parts.join(';\n') + ';\n';
    const hash = sha(body);
    const file = `${name}.${hash.slice(0, 10)}.${def.type}`;
    writeFileSync(join(outDir, file), body);
    manifest.bundles[name] = { type: def.type, file, bytes: Buffer.byteLength(body), sha256: hash, sources, imports };
}

// Drop stale outputs of this tool (never anything it did not write).
const keep = new Set(Object.values(manifest.bundles).map((b) => b.file));
for (const f of readdirSync(outDir)) {
    const owned = Object.keys(config.bundles).some((n) => f.startsWith(`${n}.`));
    if (owned && !keep.has(f)) rmSync(join(outDir, f));
}

writeFileSync(join(outDir, 'manifest.json'), JSON.stringify(manifest, null, 2) + '\n');

for (const [name, b] of Object.entries(manifest.bundles)) {
    console.log(`${name.padEnd(12)} ${String(b.bytes).padStart(8)} B  ${b.file}  (${Object.keys(b.sources).length} sources, ${Object.keys(b.imports).length} imports)`);
}
