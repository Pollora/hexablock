import { slug } from './slug.js';

document.querySelectorAll('.test-card-styled').forEach((element) => {
    element.id = slug(element.textContent);
});
