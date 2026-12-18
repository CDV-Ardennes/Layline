import { Controller } from '@hotwired/stimulus';

/*
 * « Mes feuilles »: the drawer listing the user's conversations, over the page.
 *
 * A modal <dialog> keeps the focus inside while open, closes on Escape and gives the focus back to the button. The list
 * is an HTML fragment (GET /conversations), fetched each time the drawer opens so that it is never stale.
 */
export default class extends Controller {
    static targets = ['button', 'dialog', 'list', 'confirm'];
    static values = {
        url: String,
        token: String,
        homeUrl: String,
        loginUrl: String,
    };

    disconnect() {
        this.request?.abort();
    }

    open() {
        this.dialogTarget.showModal();
        this.buttonTarget.setAttribute('aria-expanded', 'true');
        this.#load(this.urlValue, false);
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

    // the dialog closed, by its button, a tap outside or Escape
    closed(event) {
        if (event.target !== this.dialogTarget) {
            return; // the confirmation inside it
        }
        this.request?.abort();
        this.buttonTarget.setAttribute('aria-expanded', 'false');
        // the browser gives the focus back to the button; not every one does, though
        if (!document.activeElement || document.activeElement === document.body) {
            this.buttonTarget.focus();
        }
    }

    // « Afficher plus »: the next page, after the entries already shown
    more(event) {
        const button = event.currentTarget;
        button.disabled = true;
        this.#load(button.dataset.url, true);
    }

    confirmDelete(event) {
        this.pendingDelete = event.currentTarget.closest('.drawer__entry');
        this.pendingUrl = event.currentTarget.dataset.url;
        this.confirmTarget.returnValue = '';
        this.confirmTarget.showModal();
    }

    async deleteConfirmed() {
        const entry = this.pendingDelete;
        const url = this.pendingUrl;
        this.pendingDelete = null;
        this.pendingUrl = null;
        if ('delete' !== this.confirmTarget.returnValue || !entry) {
            entry?.querySelector('.drawer__delete')?.focus();
            return;
        }

        const current = this.#isCurrent(entry);
        entry.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, {
                method: 'DELETE',
                headers: { 'X-CSRF-Token': this.tokenValue, 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (401 === response.status) {
                this.#logIn();
                return;
            }
            if (!response.ok && 404 !== response.status) {
                throw new Error(`HTTP ${response.status}`);
            }
        } catch {
            entry.removeAttribute('aria-busy');
            this.#notice('La feuille n’a pas pu être supprimée. Réessayez.');
            entry.querySelector('.drawer__delete')?.focus();
            return;
        }

        if (current) {
            // the feuille on screen is gone: back to a new one
            window.location.assign(this.homeUrlValue);
            return;
        }
        this.#remove(entry);
    }

    async #load(url, append) {
        this.request?.abort();
        this.request = new AbortController();
        this.listTarget.setAttribute('aria-busy', 'true');
        if (!append) {
            this.listTarget.replaceChildren(this.#status('Chargement…'));
        }

        let html;
        try {
            const response = await fetch(url, {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                signal: this.request.signal,
            });
            if (401 === response.status) {
                this.#logIn();
                return;
            }
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            html = await response.text();
        } catch (error) {
            if ('AbortError' !== error.name) {
                this.#failed(append);
            }
            return;
        } finally {
            this.listTarget.setAttribute('aria-busy', 'false');
        }

        const page = document.createRange().createContextualFragment(html);
        if (append) {
            const firstNew = this.#append(page);
            firstNew?.querySelector('a')?.focus();
        } else {
            this.listTarget.replaceChildren(page);
        }
        this.#markCurrent();
    }

    // merges a group cut by the page into the same group above, then adds the rest
    #append(page) {
        this.listTarget.querySelector('.drawer__more')?.remove();
        let firstNew = null;
        for (const node of [...page.children]) {
            const last = this.listTarget.querySelector('.drawer__group:last-of-type');
            if (node.matches('.drawer__group') && last?.dataset.group === node.dataset.group) {
                const entries = [...node.querySelectorAll('.drawer__entry')];
                firstNew ??= entries[0];
                last.querySelector('.drawer__entries').append(...entries);
                continue;
            }
            if (node.matches('.drawer__group')) {
                firstNew ??= node.querySelector('.drawer__entry');
            }
            this.listTarget.append(node);
        }

        return firstNew;
    }

    #remove(entry) {
        const group = entry.closest('.drawer__group');
        const focusNext = entry.nextElementSibling ?? entry.previousElementSibling;
        entry.remove();
        if (group && !group.querySelector('.drawer__entry')) {
            group.remove();
        }
        if (focusNext) {
            focusNext.querySelector('a')?.focus();
        } else if (!this.listTarget.querySelector('.drawer__entry')) {
            this.listTarget.replaceChildren(this.#status('Aucune feuille pour l’instant. Vos questions et leurs réponses s’y retrouveront.'));
            this.dialogTarget.querySelector('.drawer__close').focus();
        } else {
            this.listTarget.querySelector('.drawer__entry a')?.focus();
        }
    }

    // the feuille on screen; its URL may come from history.replaceState() after its first question
    #markCurrent() {
        this.listTarget.querySelectorAll('.drawer__link').forEach((link) => {
            if (this.#isCurrent(link.closest('.drawer__entry'))) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    #isCurrent(entry) {
        const link = entry.querySelector('.drawer__link');

        return null !== link && new URL(link.href, window.location.origin).pathname === window.location.pathname;
    }

    #failed(append) {
        const message = 'La liste n’a pas pu être chargée. Réessayez.';
        if (append) {
            const more = this.listTarget.querySelector('.drawer__more');
            if (more) {
                more.disabled = false;
            }
            this.#notice(message);
            return;
        }
        this.listTarget.replaceChildren(this.#status(message));
    }

    #notice(text) {
        this.listTarget.querySelector('.drawer__notice')?.remove();
        const notice = this.#status(text);
        notice.classList.add('drawer__notice');
        notice.setAttribute('role', 'alert');
        this.listTarget.prepend(notice);
    }

    #status(text) {
        const p = document.createElement('p');
        p.className = 'drawer__empty';
        p.textContent = text;

        return p;
    }

    #logIn() {
        window.location.assign(`${this.loginUrlValue}?${new URLSearchParams({ _target_path: window.location.pathname })}`);
    }
}
