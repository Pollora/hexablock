// Shared by the editor code and the view script of the block: Rollup would put it in a chunk both import.
export const slug = (text) => String(text).trim().toLowerCase().replace(/\s+/g, '-');
