import { Marked } from 'marked';
import DOMPurify from 'dompurify';

/*
 * Renders assistant messages (Markdown written by the model) as safe HTML.
 * The model output is untrusted: everything goes through DOMPurify before reaching innerHTML.
 */
const marked = new Marked({ gfm: true, breaks: true, async: false });

// Only our own images (diagrams, flags, animations served by the media route, course diagrams of the conversation):
// no tracking pixel, no external content
const MEDIA = /^\/media\/(?:[^?#]+\.(?:png|jpe?g|gif|webp)|conversations\/[0-9a-f-]{36}\/parcours\/[a-z0-9-]+\.svg)$/i;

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

// a course diagram of the conversation, which a shared feuille opens with the token of its link
const DIAGRAM = /^\/media\/conversations\/[0-9a-f-]{36}\/parcours\/[a-z0-9-]+\.svg$/i;

/*
 * documents: URLs of the PDF of the documents drafted for this answer, in drafting order.
 * index: the references that exist (GET /references); without it, nothing is marked yet.
 * share: the token of a shared feuille, read without a login: its references are marked but open nothing, and its
 * course diagrams are fetched with the token.
 */
export function renderMarkdown(element, markdown, documents = [], index = null, { share = null } = {}) {
    element.innerHTML = DOMPurify.sanitize(marked.parse(markdown), {
        FORBID_TAGS: ['style', 'form', 'input', 'button', 'picture', 'source'],
        // data-* attributes are ours: the model can't make an element open a reference
        ALLOW_DATA_ATTR: false,
    });
    if (share) {
        element.querySelectorAll('img').forEach((img) => {
            const src = img.getAttribute('src') ?? '';
            if (DIAGRAM.test(src)) {
                img.setAttribute('src', `${src}?${new URLSearchParams({ share })}`);
            }
        });
    }
    const blocks = [...element.querySelectorAll('pre > code.language-markdown')];
    // one block per document, in order; otherwise every block is the last document drafted
    blocks.forEach((code, index) => addDocumentActions(code, documents.length === blocks.length ? documents[index] : documents.at(-1)));
    const mark = share ? referenceMark : referenceButton;
    markSources(element, index, mark);
    if (index) {
        markReferences(element, index, mark);
        markTerms(element, index, mark);
    }
}

/*
 * The cited references of an answer, repeated as badges next to its time. interactive: false on a shared feuille,
 * where they open nothing.
 */
export function showReferences(entry, index, { interactive = true } = {}) {
    const references = citedReferences(entry.querySelector('.entry__body'), index);
    entry.querySelector('.entry__refs')?.remove();
    if (references.length === 0) {
        return;
    }
    const list = document.createElement('ul');
    list.className = 'entry__refs';
    list.setAttribute('aria-label', 'Références citées');
    references.slice(0, 6).forEach(({ key, label }) => {
        const chip = document.createElement('li');
        chip.append((interactive ? referenceButton : referenceMark)(label, key));
        list.append(chip);
    });
    entry.querySelector('.entry__margin').append(list);
}

const SOURCES = /^\s*Sources?\s*:\s*/i;

/*
 * References cited by an answer, once: those of the closing "Sources :" line first, then those of the text.
 * Definitions are not listed.
 */
export function citedReferences(element, index) {
    if (!index) {
        return [];
    }
    const buttons = [
        ...element.querySelectorAll('.entry__sources [data-reference]'),
        ...element.querySelectorAll('[data-reference]:not(.term)'),
    ];
    const keys = [...new Set(buttons.map((button) => button.dataset.reference))];

    return keys.map((key) => ({ key, label: index.references[key] ?? key }));
}

// the closing "Sources :" line, each reference that exists opening its text
function markSources(element, index, mark) {
    const line = [...element.querySelectorAll(':scope > p')].reverse().find((p) => SOURCES.test(p.textContent));
    if (!line) {
        return;
    }
    line.classList.add('entry__sources');
    if (!index) {
        return;
    }
    const [prefix] = line.textContent.match(SOURCES);
    const items = line.textContent.slice(prefix.length).split(/(\s*[;,]\s*)/);
    line.replaceChildren(prefix);
    items.forEach((item, position) => {
        // odd positions are the separators
        const key = position % 2 === 0 && item.length <= 40 ? resolveReference(item.replace(/\.$/, ''), index) : null;
        if (key) {
            line.append(mark(item.replace(/\.$/, ''), key), item.endsWith('.') ? '.' : '');
        } else {
            line.append(item);
        }
    });
}

// "règle 18.2(b)", "RCV 61.1", "Annexe M", "Annexe C2.3", "cas 2" in the text of the answer (not in code, links or the
// Sources line). Same patterns as App\Infrastructure\Reference\CitedReferences, which logs the unknown ones.
const REFERENCE = /\b(?:(?:[Rr]ègles?|RCV)\s+[A-Z]?\d{1,2}(?:\.\d+)*(?:\s*\([a-z0-9]+\))*|[Aa]nnexe\s+[A-Z](?![\p{L}'’])(?:\d+(?:\.\d+)*)?(?:\s*\([a-z0-9]+\))*|[Cc]as\s+\d{1,3}\b)/gu;

function markReferences(element, index, mark) {
    textNodes(element).forEach((node) => {
        const text = node.nodeValue;
        REFERENCE.lastIndex = 0;
        if (!REFERENCE.test(text)) {
            return;
        }
        const fragment = document.createDocumentFragment();
        let last = 0;
        let marked = false;
        text.replace(REFERENCE, (match, offset) => {
            // an invented reference (« RCV 99.9 », « Cas 999 ») stays plain text
            const key = resolveReference(match, index);
            if (!key) {
                return match;
            }
            fragment.append(text.slice(last, offset), mark(match, key));
            last = offset + match.length;
            marked = true;

            return match;
        });
        if (marked) {
            fragment.append(text.slice(last));
            node.replaceWith(fragment);
        }
    });
}

// the defined terms the answer writes in italics, as the RCV do: *engagés*, *place à la marque*
function markTerms(element, index, mark) {
    element.querySelectorAll('em').forEach((em) => {
        if (em.closest('pre, code, a, button, .ref, .term, .chat__progress')) {
            return;
        }
        const key = index.terms[normalizeTerm(em.textContent)];
        if (!key) {
            return;
        }
        const button = mark('', key);
        button.className = 'term';
        em.replaceWith(button);
        button.append(em);
    });
}

function textNodes(element) {
    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT, {
        acceptNode: (node) => (node.parentElement.closest('pre, code, a, button, .ref, .term, .entry__sources, .chat__progress')
            ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT),
    });
    const nodes = [];
    while (walker.nextNode()) {
        nodes.push(walker.currentNode);
    }

    return nodes;
}

/*
 * A reference that opens its official text in a popover (reference_controller).
 */
export function referenceButton(label, key) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'ref';
    button.dataset.reference = key;
    button.dataset.action = 'reference#open';
    button.setAttribute('aria-haspopup', 'dialog');
    button.textContent = label;

    return button;
}

/*
 * A reference marked like referenceButton(), but that opens nothing: on a shared feuille, opening a reference needs a
 * login.
 */
export function referenceMark(label, key) {
    const mark = document.createElement('span');
    mark.className = 'ref';
    mark.dataset.reference = key;
    mark.textContent = label;

    return mark;
}

// how App\Infrastructure\Reference\References::resolve() reads a reference
const RULE_CITED = /^(?:r[eè]gles?|rcv)\s+([a-z]?\d+(?:\.\d+)*)((?:\s*\([a-z0-9]+\))*)$/iu;
const APPENDIX_CITED = /^annexe\s+([a-z])(\d+(?:\.\d+)*)?((?:\s*\([a-z0-9]+\))*)$/iu;
const CASE_CITED = /^cas\s+(\d+)$/iu;

/*
 * The key of a reference written loosely, « règle 18.2 (a) », « Annexe C2.3 », « Cas 2 », « Manuel du juge F.4.8 »;
 * null when the index doesn't know it.
 */
export function resolveReference(cited, index) {
    const text = cited.replace(/\s+/g, ' ').trim();
    const path = (value = '') => value.replace(/\s+/g, '').toLowerCase();
    let key;
    let match;
    if ((match = RULE_CITED.exec(text))) {
        key = `rcv-${match[1].charAt(0).toUpperCase()}${match[1].slice(1)}${path(match[2])}`;
    } else if ((match = APPENDIX_CITED.exec(text))) {
        key = match[2] ? `rcv-${match[1].toUpperCase()}${match[2]}${path(match[3])}` : `rcv-annexe-${match[1].toLowerCase()}`;
    } else if ((match = CASE_CITED.exec(text))) {
        key = `cas-${Number(match[1])}`;
    } else {
        key = documentKey(text, index);
    }

    return key && index.references[key] ? key : null;
}

// « Manuel du juge F.4.8 »: the longest document name it starts with, then a section of it by number or title
function documentKey(text, index) {
    const wanted = normalizeName(text);
    const names = Object.keys(index.documents).sort((a, b) => b.length - a.length);
    const name = names.find((candidate) => wanted === candidate || wanted.startsWith(`${candidate} `));
    if (!name) {
        return null;
    }
    const document = index.documents[name];
    const rest = wanted.slice(name.length).trim();

    return rest === '' ? document : (index.sections[document]?.[rest] ?? null);
}

// as App\Infrastructure\AI\Rag\DocumentCorpus::normalize(): ASCII lower case words, "§" and quotes don't matter
function normalizeName(text) {
    return text.replace(/œ/g, 'oe').replace(/æ/g, 'ae').replace(/Œ/g, 'OE').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .toLowerCase().replace(/['’§]/g, ' ').replace(/[^a-z0-9.()]+/g, ' ').replace(/\s+/g, ' ').trim();
}

// as App\Infrastructure\Reference\DefinedTerms::normalize(): letters and digits, « l’écart » reads as « l'écart »
function normalizeTerm(text) {
    return text.replace(/[*_]/g, '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
}

// static icons of the document actions (drawn like the rest of the interface)
const ICONS = {
    copy: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>',
    download: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>',
    pdf: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M12 11v6M9.5 14.5 12 17l2.5-2.5"/></svg>',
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
 * in a ```markdown block, which the user copies or downloads as a .md file. The PDF is made by the server
 * from the last version drafted, not from this copy.
 */
function addDocumentActions(code, pdfUrl) {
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
    if (pdfUrl) {
        actions.append(pdfButton(pdfUrl, text));
    }
    code.parentElement.before(actions);
}

/*
 * Fetched, then saved through a link: a failure (the PDF service is down) shows on the button instead of
 * opening an error page, and the download works the same on a phone.
 */
function pdfButton(url, text) {
    const button = iconButton('pdf', 'Télécharger (PDF)');
    const label = button.querySelector('span');
    label.setAttribute('role', 'status');
    button.addEventListener('click', async () => {
        button.disabled = true;
        button.classList.remove('is-failed');
        label.textContent = 'Préparation du PDF…';
        try {
            await downloadPdf(url, fileName(text));
            label.textContent = 'Télécharger (PDF)';
        } catch {
            button.classList.add('is-failed');
            label.textContent = 'PDF indisponible, réessayez';
        } finally {
            button.disabled = false;
        }
    });

    return button;
}

/*
 * Fetches a PDF made by the server, then saves it through a link: a failure throws instead of opening an error page,
 * and the download works the same on a phone. The server names the file; fallbackName is used without its name.
 */
export async function downloadPdf(url, fallbackName) {
    const response = await fetch(url, { headers: { Accept: 'application/pdf' } });
    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }
    const link = document.createElement('a');
    link.download = attachmentName(response) ?? `${fallbackName}.pdf`;
    link.href = URL.createObjectURL(await response.blob());
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

// 'attachment; filename="ic-coupe-de-printemps.pdf"'
function attachmentName(response) {
    const match = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '');

    return match ? match[1] : null;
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
