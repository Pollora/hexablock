import { registerBlockType } from '@wordpress/blocks';

/**
 * The editor runtime of hexablock-core, `window.hexablock.blocks`, defined by the `hexablock-block-editor` script the
 * shared editor script depends on. The only module of the collection that touches it: when the core's API changes,
 * only this file does.
 */
function runtime() {
    const blocks = window.hexablock?.blocks;

    if (!blocks || typeof blocks.edit !== 'function') {
        throw new Error('HexaBlock: the editor runtime of hexablock-core (script "hexablock-block-editor") is not loaded.');
    }

    return blocks;
}

/**
 * Registers a block of the collection in the editor: its view renders on the server, through the core.
 *
 * @param {object} metadata the block's block.json
 * @param {object} [settings] more settings for registerBlockType() (icon, example...). Keep attributes, supports,
 *     styles and variations in block.json: given here, they would override the server's definition in the editor.
 */
export function registerServerBlock(metadata, settings = {}) {
    const blocks = runtime();

    return registerBlockType(metadata.name, {
        ...settings,
        edit: blocks.edit(metadata),
        save: blocks.save,
    });
}
