import { defineConfig } from 'vite';
import pollora from '@pollora/vite-config';
import { wordpressPlugin } from '@roots/vite-plugin';
import { EDITOR_ENTRY, refuseBlockEditorEntries, singleClassicScript } from './scripts/vite-guards.js';

/*
 * The build of the collection: `npm run build` (scripts/build.js) runs two builds of @pollora/vite-config.
 *
 * - mode "editor": the editor script of the whole collection, resources/js/editor.js, which imports the edit.js of
 *   every block, into build/editor/ (its own manifest.json). One classic script (format iife, which Vite builds as a single chunk, dynamic imports inlined): WordPress loads
 *   it with a plain <script>. React and @wordpress/* are WordPress's globals (@roots/vite-plugin), listed in
 *   editor.deps.json.
 * - mode "blocks" (the default): what each block loads on its own (view.js, style.css, editor.css in
 *   resources/views/blocks/<block>/), with blocks: true, into build/. scripts/build.js runs it only when a block has
 *   such a file: the tool cannot build without an entry.
 *
 * A block has no index.js: the tool would build it as a separate ES module. Both builds refuse one.
 * No Tailwind: the collection's CSS follows the theme (theme.json, --wp--preset--*), see #3.
 */
const common = { type: 'plugin', layout: 'standalone', tailwind: false };

export default defineConfig(({ mode }) => (mode === 'editor'
    ? {
        plugins: [
            refuseBlockEditorEntries(),
            pollora({ ...common, blocks: false, input: [EDITOR_ENTRY], buildDirectory: 'build/editor' }),
            // blocks: false leaves @roots/vite-plugin out: the editor build adds it.
            wordpressPlugin(),
            singleClassicScript(),
        ],
        build: {
            rollupOptions: {
                output: { format: 'iife' },
            },
        },
    }
    : {
        plugins: [
            refuseBlockEditorEntries(),
            pollora({ ...common, blocks: true, input: [] }),
        ],
    }));
