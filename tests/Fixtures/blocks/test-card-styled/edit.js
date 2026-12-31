import { registerServerBlock } from '../../../js/core.js';
import metadata from './block.json';
import { slug } from './slug.js';

registerServerBlock(metadata, { example: { attributes: { anchor: slug('Styled Test Card') } } });
