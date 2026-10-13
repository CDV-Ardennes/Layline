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
    element.querySelectorAll('pre > code.language-markdown').forEach(addDocumentActions);
}

/*
 * Drafted notice of race / sailing instructions (generer_modele tool): the model copies the Markdown
 * in a ```markdown block, which the user copies or downloads as a .md file.
 */
function addDocumentActions(code) {
    const text = code.textContent;
    const actions = document.createElement('div');
    actions.className = 'chat__document-actions';

    const copy = document.createElement('button');
    copy.type = 'button';
    copy.textContent = 'Copier';
    copy.addEventListener('click', async () => {
        await navigator.clipboard.writeText(text);
        copy.textContent = 'Copié';
    });

    // the file is built on click: the answer is re-rendered at every streamed chunk
    const download = document.createElement('button');
    download.type = 'button';
    download.textContent = 'Télécharger (.md)';
    download.addEventListener('click', () => {
        const link = document.createElement('a');
        link.download = `${fileName(text)}.md`;
        link.href = URL.createObjectURL(new Blob([text], { type: 'text/markdown;charset=utf-8' }));
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    });

    actions.append(copy, download);
    code.parentElement.before(actions);
}

// "# AVIS DE COURSE" followed by the event name: "avis-de-course-championnat-de-ligue"
function fileName(text) {
    const lines = text.split('\n').map((line) => line.replace(/^#+\s*|\*+/g, '').trim()).filter(Boolean);
    const slug = lines.slice(0, 2).join(' ')
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')
        .slice(0, 80);

    return slug || 'document';
}
