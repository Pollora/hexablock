import fs from 'node:fs';
import path from 'node:path';

/** The entry of the shared editor script. */
export const EDITOR_ENTRY = 'resources/js/editor.js';

/** Where the blocks are, and the editor entries a block may not have: @pollora/vite-config builds them on their own. */
const BLOCKS = 'resources/views/blocks';
const BLOCK_EDITOR_ENTRIES = /^index\.(js|jsx|ts|tsx)$/;

/**
 * The index.js (index.jsx, index.ts, index.tsx) files of the blocks under `root`.
 *
 * @param {string} root
 * @returns {string[]} paths relative to root
 */
export function blockEditorEntries(root) {
    const blocks = path.join(root, BLOCKS);

    if (!fs.existsSync(blocks)) {
        return [];
    }

    return fs.readdirSync(blocks, { withFileTypes: true })
        .filter((entry) => entry.isDirectory() || entry.isSymbolicLink())
        .flatMap((entry) => {
            const directory = path.join(blocks, entry.name);

            return fs.statSync(directory).isDirectory()
                ? fs.readdirSync(directory).filter((file) => BLOCK_EDITOR_ENTRIES.test(file)).map((file) => `${BLOCKS}/${entry.name}/${file}`)
                : [];
        })
        .sort();
}

/**
 * Fails the build when a block has an editor entry of its own: its editor code goes in edit.js, which the shared
 * script imports. An index.js would be built as a separate ES module, which WordPress cannot load as an editor script.
 */
export function refuseBlockEditorEntries(root = process.cwd()) {
    return {
        name: 'hexablock:refuse-block-editor-entries',
        buildStart() {
            const entries = blockEditorEntries(root);

            if (entries.length > 0) {
                this.error(`HexaBlock: a block's editor code goes in edit.js, imported by ${EDITOR_ENTRY}; rename or remove ${entries.join(', ')}.`);
            }
        },
    };
}

/**
 * Fails the editor build unless it is one classic script: a single chunk, the editor entry, which imports and exports
 * nothing. WordPress loads it with a plain <script>, which cannot run import or export.
 */
export function singleClassicScript() {
    return {
        name: 'hexablock:single-classic-script',
        generateBundle(options, bundle) {
            const chunks = Object.values(bundle).filter((output) => output.type === 'chunk');
            const problems = [];

            if (options.format !== 'iife') {
                problems.push(`format is ${options.format}, not iife`);
            }

            if (chunks.length !== 1) {
                problems.push(`${chunks.length} chunks: ${chunks.map((chunk) => chunk.fileName).join(', ')}`);
            }

            for (const chunk of chunks) {
                if (chunk.facadeModuleId && !chunk.facadeModuleId.endsWith(EDITOR_ENTRY)) {
                    problems.push(`${chunk.fileName} is not built from ${EDITOR_ENTRY}`);
                }

                if (chunk.imports.length > 0 || chunk.dynamicImports.length > 0) {
                    problems.push(`${chunk.fileName} imports ${[...chunk.imports, ...chunk.dynamicImports].join(', ')}`);
                }

                if (chunk.exports.length > 0) {
                    problems.push(`${chunk.fileName} exports ${chunk.exports.join(', ')}`);
                }
            }

            if (problems.length > 0) {
                this.error(`HexaBlock: the editor script must be one classic script (${problems.join('; ')}).`);
            }
        },
    };
}
