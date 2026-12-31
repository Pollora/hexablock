/*
 * The editor script of the whole collection (handle "hexablock-editor"): one bundle, so React contexts and
 * third-party code are loaded once for every block. It runs the edit.js (or edit.jsx, edit.ts, edit.tsx) of each block of
 * resources/views/blocks/, in the order of their folder names; each one registers its block with
 * registerServerBlock() from ./core.js.
 */
import.meta.glob('../views/blocks/*/edit.{js,jsx,ts,tsx}', { eager: true });
