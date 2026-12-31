/*
 * The guards of the build (scripts/vite-guards.js), on their own: the cases a real build of the fixtures does not
 * produce, since the editor build is configured not to.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { blockEditorEntries, refuseBlockEditorEntries, singleClassicScript } from '../../scripts/vite-guards.js';

/** Runs a hook with a plugin context whose error() throws, as Rollup's does. */
function runHook(hook, ...args) {
    return hook.call({ error: (message) => { throw new Error(message); } }, ...args);
}

const chunk = (fields = {}) => ({
    type: 'chunk',
    fileName: 'assets/editor-1.js',
    facadeModuleId: '/plugin/resources/js/editor.js',
    imports: [],
    dynamicImports: [],
    exports: [],
    ...fields,
});

test('the editor bundle passes as one iife chunk of the editor entry', () => {
    const { generateBundle } = singleClassicScript();

    assert.doesNotThrow(() => runHook(generateBundle, { format: 'iife' }, { a: chunk(), b: { type: 'asset', fileName: 'editor.deps.json' } }));
});

test('the editor bundle fails when it is not one classic script', async (t) => {
    const { generateBundle } = singleClassicScript();
    const cases = {
        'an ES module': [{ format: 'es' }, { a: chunk() }, /format is es/],
        'a shared chunk': [{ format: 'iife' }, { a: chunk({ imports: ['assets/slug.js'] }), b: chunk({ fileName: 'assets/slug.js', facadeModuleId: null }) }, /2 chunks.*imports assets\/slug\.js/],
        'a dynamic import': [{ format: 'iife' }, { a: chunk({ dynamicImports: ['assets/lazy.js'] }) }, /imports assets\/lazy\.js/],
        'an export': [{ format: 'iife' }, { a: chunk({ exports: ['default'] }) }, /exports default/],
        'another entry': [{ format: 'iife' }, { a: chunk({ facadeModuleId: '/plugin/resources/views/blocks/card/index.js' }) }, /not built from resources\/js\/editor\.js/],
        'no chunk': [{ format: 'iife' }, {}, /0 chunks/],
    };

    for (const [name, [options, bundle, message]] of Object.entries(cases)) {
        await t.test(name, () => assert.throws(() => runHook(generateBundle, options, bundle), message));
    }
});

test('a block with an index file of any script extension is refused, by its path', () => {
    const root = fs.mkdtempSync(path.join(os.tmpdir(), 'hexablock-guards-'));
    const blocks = path.join(root, 'resources/views/blocks');

    for (const file of ['card/edit.js', 'card/view.js', 'grid/index.tsx', 'list/index.js', 'notes/index.md']) {
        fs.mkdirSync(path.dirname(path.join(blocks, file)), { recursive: true });
        fs.writeFileSync(path.join(blocks, file), '');
    }

    // A block folder that is a symbolic link is read too.
    const elsewhere = fs.mkdtempSync(path.join(os.tmpdir(), 'hexablock-guards-'));
    fs.writeFileSync(path.join(elsewhere, 'index.jsx'), '');
    fs.symlinkSync(elsewhere, path.join(blocks, 'linked'));

    assert.deepEqual(blockEditorEntries(root), [
        'resources/views/blocks/grid/index.tsx',
        'resources/views/blocks/linked/index.jsx',
        'resources/views/blocks/list/index.js',
    ]);
    assert.throws(() => runHook(refuseBlockEditorEntries(root).buildStart), /grid\/index\.tsx, .*linked\/index\.jsx, .*list\/index\.js/);
});

test('blocks without an index file, or no blocks folder, pass', () => {
    const root = fs.mkdtempSync(path.join(os.tmpdir(), 'hexablock-guards-'));

    assert.doesNotThrow(() => runHook(refuseBlockEditorEntries(root).buildStart));

    fs.mkdirSync(path.join(root, 'resources/views/blocks/card'), { recursive: true });
    fs.writeFileSync(path.join(root, 'resources/views/blocks/card/edit.js'), '');
    fs.writeFileSync(path.join(root, 'resources/views/blocks/stray.js'), '');

    assert.deepEqual(blockEditorEntries(root), []);
});
