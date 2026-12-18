/*
 * The shared editor script, as Vite builds it: a copy of the plugin with test blocks is built
 * (tests/bin/fixture-plugin.sh), then its bundle is run in a bare JavaScript context that holds only what WordPress
 * gives it: the wp.* globals of its dependencies and window.hexablock.blocks, the core's editor runtime.
 *
 *     npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import vm from 'node:vm';

const ROOT = path.resolve(import.meta.dirname, '../..');
const ENTRY = 'resources/js/editor.js';
/** Where the plugin reads the editor script from (EditorScript::BUILD_DIRECTORY). */
const EDITOR_BUILD = 'build/editor';

function buildPlugin(...args) {
    const destination = fs.mkdtempSync(path.join(os.tmpdir(), 'hexablock-js-'));

    execFileSync(path.join(ROOT, 'tests/bin/fixture-plugin.sh'), [destination, ...args], { stdio: 'pipe' });

    const readJson = (file) => JSON.parse(fs.readFileSync(path.join(destination, file), 'utf8'));
    const manifest = readJson(`${EDITOR_BUILD}/manifest.json`);
    const read = (key) => fs.readFileSync(path.join(destination, EDITOR_BUILD, manifest[key].file), 'utf8');
    const blocksManifest = path.join(destination, 'build/manifest.json');

    return {
        destination,
        manifest,
        blocksManifest: fs.existsSync(blocksManifest) ? readJson('build/manifest.json') : {},
        script: read(ENTRY),
        dependencies: manifest['editor.deps.json'] ? JSON.parse(read('editor.deps.json')) : [],
    };
}

/** The build's error output, when it fails. */
function buildFailure(...args) {
    try {
        buildPlugin(...args);
    } catch (error) {
        return `${error.stdout ?? ''}${error.stderr ?? ''}`;
    }

    return null;
}

/** Runs the bundle as WordPress does, a classic script, with spies for what it calls. */
function run(script, { withRuntime = true } = {}) {
    const registered = [];
    const runtime = {
        edit: (metadata) => ({ editOf: metadata.name }),
        save: () => null,
    };
    const element = {
        createContext: (value) => ({ value }),
        useContext: (context) => context.value,
        createElement: (type, props, ...children) => ({ type, props, children }),
    };
    const context = {
        wp: {
            blocks: { registerBlockType: (name, settings) => registered.push({ name, settings }) },
            element,
        },
    };

    context.window = context;

    if (withRuntime) {
        context.hexablock = { blocks: runtime };
    }

    vm.runInNewContext(script, context, { filename: 'editor.js' });

    return { registered, runtime };
}

// Built once per case: building takes a few seconds.
const blocks = buildPlugin();
const unstyled = buildPlugin('test-card');
const empty = buildPlugin('--no-blocks');

test('the editor code of every block is one file, the only chunk of the editor build', () => {
    for (const { manifest } of [blocks, unstyled, empty]) {
        const scripts = Object.entries(manifest).filter(([, chunk]) => chunk.file.endsWith('.js'));

        assert.deepEqual(scripts.map(([key]) => key), [ENTRY]);
        assert.deepEqual(manifest[ENTRY].imports ?? [], []);
        assert.deepEqual(manifest[ENTRY].dynamicImports ?? [], []);
    }
});

test('the script loads as a classic script, even when a block\'s editor code and view script share a module', () => {
    // test-card-styled imports slug.js from its edit.js and from its view.js.
    assert.ok(blocks.blocksManifest['resources/views/blocks/test-card-styled/view.js']);

    for (const { script } of [blocks, unstyled, empty]) {
        assert.doesNotThrow(() => new vm.Script(script));
    }

    const { registered } = run(blocks.script);
    assert.equal(JSON.stringify(registered[1].settings.example), '{"attributes":{"anchor":"styled-test-card"}}');
});

test('the block builds keep what each block loads on its own, and no editor code', () => {
    const scripts = Object.entries(blocks.blocksManifest).filter(([, chunk]) => chunk.isEntry && chunk.file.endsWith('.js'));

    assert.deepEqual(scripts.map(([key]) => key), ['resources/views/blocks/test-card-styled/view.js']);
    assert.ok(blocks.blocksManifest['resources/views/blocks/test-card-styled/style.css']);
});

test('it registers every block, in the order of their folders, with the edit and save of the core runtime', () => {
    const { registered, runtime } = run(blocks.script);

    assert.deepEqual(registered.map(({ name }) => name), ['hexablock/test-card', 'hexablock/test-card-styled']);

    for (const { name, settings } of registered) {
        assert.deepEqual(settings.edit, { editOf: name });
        assert.equal(settings.save, runtime.save);
    }
});

test('React, JSX and @wordpress/* come from WordPress, not from the bundle', () => {
    for (const build of [blocks, unstyled]) {
        const { registered } = run(build.script);
        const icon = registered[0].settings.icon();

        // JSX compiled to wp.element.createElement, and the context read through wp.element.
        assert.equal(icon.type, 'svg');
        assert.equal(icon.props['data-shape'], 'square');
        assert.doesNotMatch(build.script, /from\s*["']@wordpress\/|require\(|react-dom|ReactSharedInternals|__SECRET_INTERNALS/);
        assert.deepEqual([...build.dependencies].sort(), ['wp-blocks', 'wp-element']);
    }
});

test('nothing of the build tools ships in the build', () => {
    for (const build of [blocks, unstyled, empty]) {
        assert.doesNotMatch(build.script, /laravel|vite\/|@pollora/i);
    }
});

test('a block with an index.js fails the build, which names it', () => {
    const output = buildFailure('test-card', 'tests/Fixtures/invalid-blocks/legacy-index');

    assert.notEqual(output, null, 'the build passed');
    assert.match(output, /legacy-index\/index\.js/);
});

test('without the core runtime, the script says what is missing', () => {
    assert.throws(() => run(blocks.script, { withRuntime: false }), /hexablock-block-editor/);
});

test('with no block, the script registers nothing', () => {
    assert.deepEqual(run(empty.script).registered, []);
    assert.deepEqual(empty.dependencies, []);
});
