import { Marked } from 'marked';
import DOMPurify from 'dompurify';

/*
 * Renders assistant messages (Markdown written by the model) as safe HTML.
 * The model output is untrusted: everything goes through DOMPurify before reaching innerHTML.
 */
const marked = new Marked({ gfm: true, breaks: true, async: false });

DOMPurify.addHook('afterSanitizeAttributes', (node) => {
    if (node.tagName === 'A') {
        node.setAttribute('target', '_blank');
        node.setAttribute('rel', 'noopener noreferrer');
    }
});

export function renderMarkdown(element, markdown) {
    element.innerHTML = DOMPurify.sanitize(marked.parse(markdown), {
        FORBID_TAGS: ['img', 'style', 'form', 'input', 'button'],
    });
}
