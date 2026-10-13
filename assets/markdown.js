import { Marked } from 'marked';
import DOMPurify from 'dompurify';

/*
 * Renders assistant messages (Markdown written by the model) as safe HTML.
 * The model output is untrusted: everything goes through DOMPurify before reaching innerHTML.
 */
const marked = new Marked({ gfm: true, breaks: true, async: false });

// Only our own images (diagrams, flags, animations served by the media route): no tracking pixel, no external content
const MEDIA = /^\/media\/[^?#]+\.(?:png|jpe?g|gif|webp)$/i;

DOMPurify.addHook('afterSanitizeAttributes', (node) => {
    if (node.tagName === 'A') {
        node.setAttribute('target', '_blank');
        node.setAttribute('rel', 'noopener noreferrer');
    }
    if (node.tagName === 'IMG') {
        if (!MEDIA.test(node.getAttribute('src') ?? '')) {
            node.remove();

            return;
        }
        node.setAttribute('loading', 'lazy');
        node.removeAttribute('srcset');
    }
});

export function renderMarkdown(element, markdown) {
    element.innerHTML = DOMPurify.sanitize(marked.parse(markdown), {
        FORBID_TAGS: ['style', 'form', 'input', 'button', 'picture', 'source'],
    });
}
