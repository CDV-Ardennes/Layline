import { Controller } from '@hotwired/stimulus';
import { downloadPdf } from '../markdown.js';

// the model writes in a minute at most: past this, the update from Mercure was lost (connection cut, worker down)
const TIMEOUT = 180_000;

/*
 * « Résumé de la feuille (PDF) », at the end of the sheet. The summary is written by a model in the background: the
 * page waits for its "digest" update from Mercure, which chat_controller forwards (chat:digest, chat:digest-failed),
 * then downloads the PDF. A summary already written is downloaded at once.
 */
export default class extends Controller {
    static targets = ['button', 'status'];
    static values = {
        // POST: asks for the summary; set once the conversation exists
        url: String,
        loginUrl: String,
        // the conversation has an answer to summarise
        answered: Boolean,
        // an answer is being generated, or a question card waits for its answers
        busy: Boolean,
    };

    connect() {
        this.pending = false;
    }

    disconnect() {
        clearTimeout(this.timeout);
    }

    async request() {
        if (this.pending) {
            return;
        }
        this.#wait('Rédaction du résumé…');
        try {
            const response = await fetch(this.urlValue, { method: 'POST', headers: { Accept: 'application/json' } });
            if (401 === response.status) {
                // the session has expired
                window.location.assign(`${this.loginUrlValue}?${new URLSearchParams({ _target_path: window.location.pathname })}`);
                return;
            }
            const data = await response.json().catch(() => ({}));
            if (409 === response.status) {
                this.#fail(data.message ?? 'La feuille pourra être résumée une fois la réponse rédigée.');
                return;
            }
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            if (data.url) {
                // already written: it covers the whole conversation
                await this.#download(data.url);
                return;
            }
            // 202: the "digest" update brings the URL
            this.timeout = setTimeout(() => this.failed(), TIMEOUT);
        } catch {
            this.#fail('Le résumé n’a pas pu être demandé. Réessayez.');
        }
    }

    // chat:digest, from Mercure: the summary is written
    async ready(event) {
        if (this.pending) {
            await this.#download(event.detail.url);
        }
    }

    // chat:digest-failed, from Mercure
    failed() {
        if (this.pending) {
            this.#fail('Le résumé n’a pas pu être rédigé. Réessayez.');
        }
    }

    // chat:busy: an answer is being generated, or a question card waits for its answers
    setBusy(event) {
        this.busyValue = event.detail.busy;
    }

    // chat:answered: the conversation has an answer to summarise
    answer() {
        this.answeredValue = true;
    }

    // chat:started: the first question created the conversation
    start(event) {
        this.urlValue = `${event.detail.url}/digest`;
    }

    urlValueChanged() {
        this.#render();
    }

    answeredValueChanged() {
        this.#render();
    }

    busyValueChanged() {
        this.#render();
    }

    async #download(url) {
        clearTimeout(this.timeout);
        this.#wait('Préparation du PDF…');
        try {
            await downloadPdf(url, 'resume');
            this.pending = false;
            this.statusTarget.textContent = '';
            this.#idle();
        } catch {
            this.#fail('PDF indisponible. Réessayez.');
        }
    }

    #wait(status) {
        this.pending = true;
        this.buttonTarget.disabled = true;
        this.statusTarget.classList.remove('is-failed');
        this.statusTarget.textContent = status;
    }

    #fail(message) {
        clearTimeout(this.timeout);
        this.pending = false;
        this.statusTarget.textContent = message;
        this.statusTarget.classList.add('is-failed');
        this.#idle();
    }

    #idle() {
        this.buttonTarget.disabled = false;
    }

    #render() {
        this.element.hidden = !(this.answeredValue && this.urlValue && !this.busyValue);
    }
}
