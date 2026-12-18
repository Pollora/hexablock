import { createContext, useContext } from '@wordpress/element';
import { registerServerBlock } from '../../../js/core.js';
import metadata from './block.json';

// A context and JSX, to check that both come from WordPress's React, not from a copy in the bundle.
const Shape = createContext('square');

function Icon() {
    const shape = useContext(Shape);

    return <svg viewBox="0 0 24 24" data-shape={shape}><rect x="4" y="4" width="16" height="16" /></svg>;
}

registerServerBlock(metadata, { icon: Icon });
