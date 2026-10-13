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
    markSources(element);
    markRules(element);
}

const SOURCES = /^\s*Sources?\s*:\s*/i;

/*
 * References of the closing "Sources :" line ("RCV 18.3", "Cas 133", "Manuel du juge F.4.8").
 */
export function sources(element, marks = []) {
    const line = element.querySelector('.entry__sources');
    const listed = line ? line.textContent.replace(SOURCES, '').split(/\s*[;,]\s*/) : [];
    // rules cited in the text but missing from the Sources line: "règle 32.1(b)" becomes "RCV 32.1(b)"
    const cited = [...marks].map((mark) => mark.textContent.replace(/^(?:[Rr]ègles?|RCV)\s+/, 'RCV ').replace(/^annexe/, 'Annexe'));
    const references = [...listed, ...cited]
        .map((reference) => reference.replace(/\.$/, '').replace(/\s+/g, ' ').trim())
        .filter((reference) => reference !== '' && reference.length <= 40);

    return [...new Map(references.map((reference) => [reference.toLowerCase(), reference])).values()];
}

function markSources(element) {
    const line = [...element.querySelectorAll(':scope > p')].reverse().find((p) => SOURCES.test(p.textContent));
    line?.classList.add('entry__sources');
}

// "règle 18.2(b)", "règles 31 et 44", "RCV 61.1" in the text of the answer (not in code or the Sources line)
const RULE = /\b(?:(?:[Rr]ègles?|RCV)\s+\d{1,2}(?:\.\d+)*(?:\s*\([a-z0-9]+\))*|[Aa]nnexe\s+[A-Z](?![\p{L}'’])(?:\d+(?:\.\d+)*)?)/gu;

function markRules(element) {
    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT, {
        acceptNode: (node) => (node.parentElement.closest('pre, code, a, mark, .entry__sources, .chat__progress')
            ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT),
    });
    const nodes = [];
    while (walker.nextNode()) {
        nodes.push(walker.currentNode);
    }
    nodes.forEach((node) => {
        const text = node.nodeValue;
        RULE.lastIndex = 0;
        if (!RULE.test(text)) {
            return;
        }
        const fragment = document.createDocumentFragment();
        let last = 0;
        text.replace(RULE, (match, offset) => {
            fragment.append(text.slice(last, offset));
            const mark = document.createElement('mark');
            mark.className = 'rule';
            mark.textContent = match;
            fragment.append(mark);
            last = offset + match.length;

            return match;
        });
        fragment.append(text.slice(last));
        node.replaceWith(fragment);
    });
}

// static icons of the document actions (drawn like the rest of the interface)
const ICONS = {
    copy: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>',
    download: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>',
};

function iconButton(icon, label) {
    const button = document.createElement('button');
    button.type = 'button';
    button.innerHTML = ICONS[icon];
    const text = document.createElement('span');
    text.textContent = label;
    button.append(text);

    return button;
}

/*
 * Drafted notice of race / sailing instructions (generer_modele tool): the model copies the Markdown
 * in a ```markdown block, which the user copies or downloads as a .md file.
 */
function addDocumentActions(code) {
    const text = code.textContent;
    const actions = document.createElement('div');
    actions.className = 'chat__document-actions';

    const copy = iconButton('copy', 'Copier');
    copy.addEventListener('click', async () => {
        await navigator.clipboard.writeText(text);
        copy.querySelector('span').textContent = 'Copié';
    });

    // the file is built on click: the answer is re-rendered at every streamed chunk
    const download = iconButton('download', 'Télécharger (.md)');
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
