/* Printed paper and answer key: draw the equations, then the page is ready to print. */
import katex from 'katex';
import 'katex/contrib/mhchem';

document.querySelectorAll('[data-type="inline-math"], [data-type="block-math"]').forEach((node) => {
    node.innerHTML = katex.renderToString(node.dataset.latex || '', { throwOnError: false, displayMode: node.dataset.type === 'block-math' });
});
