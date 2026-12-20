import { Controller } from '@hotwired/stimulus';

// a phone: the text opens in a bottom sheet, within reach of the thumb
const SHEET = window.matchMedia('(max-width: 45rem)');
const GAP = 8;

/*
 * The official text of a cited reference (a rule, a case, a section, a definition), opened by a tap on it: in a
 * popover next to it on a wide screen, in a bottom sheet on a phone. One at a time.
 *
 * A modal <dialog>: the focus moves into it and stays there, Escape closes it, and the focus goes back to the
 * reference. The text is an HTML fragment (GET /references/{key}) rendered by the server from the books, never from
 * the model. A definition or a sub-rule opened from inside comes with « Retour », back to the text before it.
 */
export default class extends Controller {
    static targets = ['dialog', 'content', 'back'];
    static values = {
        url: String,
        loginUrl: String,
    };

    connect() {
        this.texts = new Map();
        this.history = [];
        this.current = null;
    }

    disconnect() {
        this.request?.abort();
    }

    open(event) {
        const key = event.currentTarget.dataset.reference;
        if (!key || !this.hasDialogTarget) {
            return;
        }
        event.preventDefault();

        if (this.dialogTarget.open && this.dialogTarget.contains(event.currentTarget)) {
            if (key === this.current) {
                return;
            }
            this.history.push(this.current);
        } else {
            this.trigger = event.currentTarget;
            this.history = [];
            if (!this.dialogTarget.open) {
                this.dialogTarget.showModal();
            }
        }
        this.#show(key);
    }

    back() {
        const key = this.history.pop();
        if (key) {
            this.#show(key);
        }
    }

    close() {
        this.dialogTarget.close();
    }

    // a tap outside the panel lands on the dialog itself, whose backdrop fills the viewport
    closeOnBackdrop(event) {
        if (event.target === this.dialogTarget) {
            this.close();
        }
    }

    // closed by its button, a tap outside or Escape: the focus goes back to the reference
    closed() {
        this.request?.abort();
        this.history = [];
        this.current = null;
        if (this.trigger?.isConnected) {
            this.trigger.focus();
        }
        this.trigger = null;
    }

    // next to the reference, below it when there is room, else above; inside the viewport
    place() {
        const dialog = this.dialogTarget;
        if (!dialog.open || SHEET.matches || !this.trigger?.isConnected) {
            dialog.style.removeProperty('top');
            dialog.style.removeProperty('left');

            return;
        }
        const anchor = this.trigger.getBoundingClientRect();
        const { offsetWidth: width, offsetHeight: height } = dialog;
        const below = window.innerHeight - anchor.bottom - GAP;
        const above = anchor.top - GAP;
        let top = below >= height || below >= above ? anchor.bottom + GAP : anchor.top - GAP - height;
        top = Math.max(GAP, Math.min(top, window.innerHeight - height - GAP));
        const left = Math.max(GAP, Math.min(anchor.left, window.innerWidth - width - GAP));
        dialog.style.top = `${Math.round(top)}px`;
        dialog.style.left = `${Math.round(left)}px`;
    }

    async #show(key) {
        this.current = key;
        this.backTarget.hidden = this.history.length === 0;
        this.contentTarget.setAttribute('aria-busy', 'true');
        if (!this.texts.has(key)) {
            this.contentTarget.replaceChildren(note('Chargement…'));
            this.place();
        }

        try {
            const html = this.texts.get(key) ?? await this.#fetch(key);
            if (key !== this.current) {
                return; // another reference was opened meanwhile
            }
            this.texts.set(key, html);
            this.contentTarget.innerHTML = html;
        } catch (error) {
            if (error.name === 'AbortError' || key !== this.current) {
                return;
            }
            this.contentTarget.replaceChildren(note(error.message === 'HTTP 404'
                ? 'Cette référence est introuvable.'
                : 'Le texte n’a pas pu être chargé. Réessayez.'));
        }

        this.contentTarget.setAttribute('aria-busy', 'false');
        this.contentTarget.scrollTop = 0;
        this.place();
        (this.contentTarget.querySelector('.reference__title') ?? this.contentTarget).focus({ preventScroll: true });
    }

    async #fetch(key) {
        this.request?.abort();
        this.request = new AbortController();
        const response = await fetch(`${this.urlValue}/${encodeURIComponent(key)}`, {
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            signal: this.request.signal,
        });
        if (401 === response.status) {
            // the session has expired: back here once logged in
            window.location.assign(`${this.loginUrlValue}?${new URLSearchParams({ _target_path: window.location.pathname })}`);
            throw new DOMException('Logging in', 'AbortError');
        }
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        return response.text();
    }
}

function note(text) {
    const paragraph = document.createElement('p');
    paragraph.className = 'reference__note';
    paragraph.textContent = text;

    return paragraph;
}
