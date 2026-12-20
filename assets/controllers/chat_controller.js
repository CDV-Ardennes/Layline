import { Controller } from '@hotwired/stimulus';
import { citedReferences, referenceButton, renderMarkdown } from '../markdown.js';

// A question asked before logging in, sent once the visitor is back from Coupée on the same page
const PENDING_QUESTION = 'layline.pendingQuestion';

/*
 * Sends questions to the server and renders the answer streamed through Mercure.
 */
export default class extends Controller {
    static targets = ['messages', 'input', 'submit', 'home', 'sheet', 'form'];
    static values = {
        hubUrl: String,
        startUrl: String,
        askUrl: String,
        answerUrl: String,
        topic: String,
        loginUrl: String,
        referencesUrl: String,
        authenticated: Boolean,
    };

    connect() {
        // the Markdown of each answer shown, to render it again once the references are known
        this.answers = new Map();
        this.references = null;
        // history is rendered by Twig as raw Markdown text
        this.messagesTarget.querySelectorAll('.entry--assistant:not(.entry--questions)').forEach((entry) => {
            this.#showAnswer(entry, this.#body(entry).textContent, documents(entry));
        });
        this.#loadReferences();
        if (this.messagesTarget.children.length > 0) {
            this.#scroll();
        }

        if (this.topicValue) {
            this.#subscribe(this.topicValue);
        }

        // a question card waits for its answers: the user answers it first
        if (this.messagesTarget.querySelector('[data-controller~="questions"]')) {
            this.#setBusy(true);
        }

        this.#askPendingQuestion();
    }

    disconnect() {
        this.eventSource?.close();
        this.#stopProgress();
    }

    submitOnEnter(event) {
        if (!event.shiftKey) {
            event.preventDefault();
            this.formTarget.requestSubmit();
        }
    }

    // home page: a suggested question is asked as is
    suggest(event) {
        this.inputTarget.value = event.currentTarget.textContent.trim();
        this.formTarget.requestSubmit();
    }

    async ask(event) {
        event.preventDefault();
        const question = this.inputTarget.value.trim();
        if (!question) {
            return;
        }
        if (!this.authenticatedValue) {
            this.#logInToAsk(question);
            return;
        }

        this.#setBusy(true);
        this.#leaveHome();
        this.#append('user', question);
        this.answer = this.#append('assistant', '');
        this.answerMarkdown = '';
        this.answer.classList.add('entry--pending');
        this.#startProgress(this.answer, 'Envoi de la question…');
        this.inputTarget.value = '';

        try {
            const response = await fetch(this.askUrlValue || this.startUrlValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ question }),
            });
            if (401 === response.status) {
                // the session has expired
                this.#progressStep('Connexion avec Coupée…');
                this.#logInToAsk(question);
                return;
            }
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();
            this.#progressStep('En attente de l’assistant…');
            if (!this.askUrlValue) {
                // First question: the server created the conversation
                this.askUrlValue = `${data.url}/messages`;
                this.answerUrlValue = `${data.url}/answers`;
                history.replaceState({}, '', data.url);
                this.#subscribe(data.topic);
                this.dispatch('started', { detail: { url: data.url } });
            }
        } catch {
            this.#fail();
        }
    }

    // the answers of a question card (questions_controller), sent in one message and shown as a recap
    async answerQuestions(event) {
        const { answers, generateNow } = event.detail;
        const card = event.target;
        try {
            const response = await fetch(this.answerUrlValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ answers, generateNow }),
            });
            if (401 === response.status) {
                // the session has expired: the card is shown again once back
                window.location.assign(`${this.loginUrlValue}?${new URLSearchParams({ _target_path: window.location.pathname })}`);
                return;
            }
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();
            const entry = card.closest('.entry');
            this.#body(entry).replaceChildren(collapsed(answers.length));
            const recapEntry = this.#append('user', '');
            this.#body(recapEntry).replaceChildren(recap(data.message.answers ?? [], generateNow));
            this.answer = this.#append('assistant', '');
            this.answerMarkdown = '';
            this.answer.classList.add('entry--pending');
            this.#startProgress(this.answer, 'En attente de l’assistant…');
        } catch {
            // the card stays, to send again
            card.setAttribute('data-questions-busy-value', 'false');
            const warning = card.querySelector('.card__warning');
            if (warning) {
                warning.textContent = 'Les réponses n’ont pas pu être envoyées. Réessayez.';
                warning.hidden = false;
            }
        }
    }

    // asking needs a login: the question waits in this tab while the visitor logs in with Coupée, who comes back here
    #logInToAsk(question) {
        const page = window.location.pathname;
        sessionStorage.setItem(PENDING_QUESTION, JSON.stringify({ question, page }));
        window.location.assign(`${this.loginUrlValue}?${new URLSearchParams({ _target_path: page })}`);
    }

    #askPendingQuestion() {
        let pending;
        try {
            pending = JSON.parse(sessionStorage.getItem(PENDING_QUESTION) ?? 'null');
        } catch {
            pending = null;
        }
        if (!this.authenticatedValue || pending?.page !== window.location.pathname || !pending.question) {
            return;
        }

        sessionStorage.removeItem(PENDING_QUESTION);
        this.inputTarget.value = pending.question;
        this.formTarget.requestSubmit();
    }

    #subscribe(topic) {
        const url = new URL(this.hubUrlValue, window.location.origin);
        url.searchParams.append('match', topic);

        this.eventSource?.close();
        this.eventSource = new EventSource(url);

        this.eventSource.addEventListener('progress', (event) => {
            // what the assistant is doing, until the first text of the answer arrives
            const answer = this.#currentAnswer();
            if (this.answerMarkdown === '') {
                if (!this.progress) {
                    this.#startProgress(answer, null);
                }
                this.#progressStep(JSON.parse(event.data).label);
            }
        });
        this.eventSource.addEventListener('delta', (event) => {
            const answer = this.#currentAnswer();
            this.#stopProgress();
            this.answerMarkdown += JSON.parse(event.data).text;
            renderMarkdown(this.#body(answer), this.answerMarkdown, [], this.references);
            this.#scroll();
        });
        this.eventSource.addEventListener('done', (event) => {
            // The full answer also covers deltas published before we subscribed
            const answer = this.#currentAnswer();
            this.#stopProgress();
            const { content, documents: pdfs = [], questions = null } = JSON.parse(event.data);
            answer.classList.remove('entry--pending');
            this.answer = null;
            if (questions) {
                // a question card instead of an answer: the composer waits for its answers
                this.#showCard(answer, questions);
                this.#setBusy(true);
                return;
            }
            answer.dataset.documents = JSON.stringify(pdfs);
            this.#showAnswer(answer, content, pdfs);
            this.dispatch('answered');
            this.#setBusy(false);
            this.#scroll();
        });
        this.eventSource.addEventListener('title', (event) => {
            // the title written after the first answer names the browser tab, like a reloaded page
            document.title = `${JSON.parse(event.data).title} · Layline`;
        });
        // the summary of the conversation (digest_controller), asked from this page or another one
        this.eventSource.addEventListener('digest', (event) => {
            this.dispatch('digest', { detail: JSON.parse(event.data) });
        });
        this.eventSource.addEventListener('digest-failed', () => {
            this.dispatch('digest-failed');
        });
        this.eventSource.addEventListener('error', (event) => {
            // Mercure "error" updates carry data; connection errors don't and are retried by EventSource
            if (event.data) {
                this.#fail();
            }
        });
    }

    #showCard(answer, questions) {
        answer.classList.add('entry--questions');
        answer.querySelector('.entry__kind').textContent = 'Questions';
        const card = document.createElement('section');
        card.id = `card-${Date.now()}`;
        card.dataset.controller = 'questions';
        card.dataset.questionsSetValue = JSON.stringify(questions);
        card.dataset.questionsFocusValue = 'true';
        this.#body(answer).replaceChildren(card);
    }

    #currentAnswer() {
        if (!this.answer) {
            this.answer = this.#append('assistant', '');
            this.answerMarkdown = '';
        }

        return this.answer;
    }

    /*
     * An exchange entry: a line with time, kind and cited references, then the question or the answer.
     */
    #append(role, content) {
        const item = document.createElement('li');
        item.className = `entry entry--${role} entry--new`;
        item.addEventListener('animationend', () => item.classList.remove('entry--new'), { once: true });

        const margin = document.createElement('div');
        margin.className = 'entry__margin';
        const time = document.createElement('time');
        const now = new Date();
        time.dateTime = now.toISOString();
        time.textContent = clock(now);
        const kind = document.createElement('span');
        kind.className = 'entry__kind';
        kind.textContent = role === 'user' ? 'Question' : 'Réponse';
        margin.append(time, kind);

        const body = document.createElement('div');
        body.className = 'entry__body';
        body.textContent = content;

        item.append(margin, body);
        this.messagesTarget.append(item);
        this.#scroll();

        return item;
    }

    // first question: the home page gives way to the conversation, the question field is pinned under it
    #leaveHome() {
        if (!this.hasHomeTarget) {
            return;
        }
        // the form lives in the home page until then: move it out before removing the home page
        const form = this.formTarget;
        form.classList.remove('composer--home');
        this.sheetTarget.append(form);
        this.homeTarget.remove();
        this.sheetTarget.hidden = false;
        this.element.classList.remove('chat--home');
    }

    #body(entry) {
        return entry.querySelector('.entry__body');
    }

    #showAnswer(entry, markdown, pdfs) {
        this.answers.set(entry, { markdown, pdfs });
        renderMarkdown(this.#body(entry), markdown, pdfs, this.references);
        this.#showReferences(entry);
    }

    /*
     * The references that exist, to make them open their text (reference_controller). Kept by the browser: the texts
     * only change with a deploy. Without them, the answers stay as they are.
     */
    async #loadReferences() {
        if (!this.authenticatedValue || !this.referencesUrlValue) {
            return;
        }
        try {
            const response = await fetch(this.referencesUrlValue, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) {
                return;
            }
            this.references = await response.json();
        } catch {
            return;
        }
        this.answers.forEach(({ markdown, pdfs }, entry) => {
            if (entry.isConnected) {
                this.#showAnswer(entry, markdown, pdfs);
            }
        });
    }

    // the cited references, repeated as badges next to the time
    #showReferences(entry) {
        const references = citedReferences(this.#body(entry), this.references);
        entry.querySelector('.entry__refs')?.remove();
        if (references.length === 0) {
            return;
        }
        const list = document.createElement('ul');
        list.className = 'entry__refs';
        list.setAttribute('aria-label', 'Références citées');
        references.slice(0, 6).forEach(({ key, label }) => {
            const chip = document.createElement('li');
            chip.append(referenceButton(label, key));
            list.append(chip);
        });
        entry.querySelector('.entry__margin').append(list);
    }

    /*
     * Progress panel shown in the pending answer: completed steps, current step, elapsed time.
     */
    #startProgress(answer, firstStep) {
        this.#stopProgress();

        const panel = document.createElement('div');
        panel.className = 'chat__progress';
        panel.setAttribute('role', 'status');
        panel.innerHTML = `
            <ol class="chat__steps"></ol>
            <p class="chat__current">
                <time></time>
                <span class="chat__label"></span>
                <span class="chat__elapsed"></span>
            </p>
            <p class="chat__hint" hidden>La consultation du Livre des cas ou des annexes peut prendre une à deux minutes.</p>`;
        this.#body(answer).replaceChildren(panel);

        const started = Date.now();
        this.progress = {
            panel,
            steps: panel.querySelector('.chat__steps'),
            label: panel.querySelector('.chat__label'),
            time: panel.querySelector('.chat__current time'),
            elapsed: panel.querySelector('.chat__elapsed'),
            hint: panel.querySelector('.chat__hint'),
            timer: setInterval(() => {
                const seconds = Math.round((Date.now() - started) / 1000);
                this.progress.elapsed.textContent = `${seconds} s`;
                this.progress.hint.hidden = seconds < 45;
            }, 1000),
        };
        if (firstStep) {
            this.#progressStep(firstStep);
        }
    }

    #progressStep(label) {
        if (!this.progress) {
            return;
        }
        const previous = this.progress.label.textContent;
        if (previous === label) {
            return;
        }
        if (previous) {
            const done = document.createElement('li');
            const time = document.createElement('time');
            time.textContent = this.progress.time.textContent;
            const text = document.createElement('span');
            text.textContent = previous.replace(/…$/, '');
            done.append(time, text);
            this.progress.steps.append(done);
        }
        this.progress.label.textContent = label;
        this.progress.time.textContent = clock(new Date(), true);
        this.#scroll();
    }

    #stopProgress() {
        if (!this.progress) {
            return;
        }
        clearInterval(this.progress.timer);
        this.progress.panel.remove();
        this.progress = null;
    }

    #fail() {
        this.#stopProgress();
        const answer = this.#currentAnswer();
        this.#body(answer).textContent = 'La réponse n’a pas pu être générée. Reposez votre question ; si l’erreur persiste, rechargez la page.';
        answer.querySelector('.entry__kind').textContent = 'Erreur';
        answer.classList.remove('entry--pending');
        answer.classList.add('entry--error');
        this.answer = null;
        this.#setBusy(false);
    }

    #setBusy(busy) {
        // the summary button waits too (digest_controller)
        this.dispatch('busy', { detail: { busy } });
        if (!this.hasSubmitTarget) {
            return;
        }
        this.submitTarget.disabled = busy;
        this.inputTarget.disabled = busy;
        if (!busy) {
            this.inputTarget.focus();
        }
    }

    #scroll() {
        window.scrollTo({ top: document.documentElement.scrollHeight });
    }
}

// URLs of the PDF of the documents drafted for an answer of the history
function documents(entry) {
    try {
        return JSON.parse(entry.dataset.documents ?? '[]');
    } catch {
        return [];
    }
}

// "14:32", as the entry line shows it
function clock(date, seconds = false) {
    return date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', ...(seconds ? { second: '2-digit' } : {}) });
}

// an answered question card: a short line, the answers are in the recap under it
function collapsed(count) {
    const line = document.createElement('p');
    line.className = 'entry__collapsed';
    line.textContent = `${count} question${count > 1 ? 's' : ''}`;

    return line;
}

// the answers to a question card, question → answer, as templates/chat/_recap.html.twig renders them
function recap(answers, generateNow) {
    const list = document.createElement('dl');
    list.className = 'recap';
    answers.forEach(({ question, answer }) => {
        const row = document.createElement('div');
        const term = document.createElement('dt');
        term.textContent = question;
        const value = document.createElement('dd');
        value.textContent = answer ?? 'Sans réponse';
        if (answer === null) {
            value.className = 'recap__none';
        }
        row.append(term, value);
        list.append(row);
    });
    if (!generateNow) {
        return list;
    }
    const fragment = document.createDocumentFragment();
    const note = document.createElement('p');
    note.className = 'recap__generate';
    note.textContent = 'Générer maintenant';
    fragment.append(list, note);

    return fragment;
}
