/*
 * npm run build: the editor script, then the files the blocks load on their own (see vite.config.js).
 * npm run watch: the same, rebuilt on each change.
 */
import { build } from 'vite';
import { blockEntries } from '@pollora/vite-config';

const watch = process.argv.includes('--watch') ? {} : null;
const builds = [build({ mode: 'editor', build: { watch } })];

if (Object.keys(blockEntries(process.cwd())).length > 0) {
    builds.push(build({ mode: 'blocks', build: { watch } }));
}

try {
    await Promise.all(builds);
} catch (error) {
    console.error(error.message);
    process.exit(1);
}
