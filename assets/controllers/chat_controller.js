import { Controller } from '@hotwired/stimulus';
import { renderMarkdown } from '../markdown.js';

/*
 * Sends questions to the server and renders the answer streamed through Mercure.
 */
export default class extends Controller {
    static targets = ['messages', 'input', 'submit'];
    static values = {
        hubUrl: String,
        startUrl: String,
        askUrl: String,
        topic: String,
    };

    connect() {
        // history is rendered by Twig as raw Markdown text
        this.messagesTarget.querySelectorAll('.chat__message--assistant').forEach((message) => {
            renderMarkdown(message, message.textContent);
        });

        if (this.topicValue) {
            this.#subscribe(this.topicValue);
        }
    }

    disconnect() {
        this.eventSource?.close();
        this.#stopProgress();
    }

    submitOnEnter(event) {
        if (!event.shiftKey) {
            event.preventDefault();
            this.element.querySelector('form').requestSubmit();
        }
    }

    async ask(event) {
        event.preventDefault();
        const question = this.inputTarget.value.trim();
        if (!question) {
            return;
        }

        this.#setBusy(true);
        this.#append('user', question);
        this.answer = this.#append('assistant', '');
        this.answerMarkdown = '';
        this.answer.classList.add('chat__message--pending');
        this.#startProgress(this.answer, 'Envoi de la question…');
        this.inputTarget.value = '';

        try {
            const response = await fetch(this.askUrlValue || this.startUrlValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ question }),
            });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();
            this.#progressStep('En attente de l’assistant…');
            if (!this.askUrlValue) {
                // First question: the server created the conversation
                this.askUrlValue = `${data.url}/messages`;
                history.replaceState({}, '', data.url);
                this.#subscribe(data.topic);
            }
        } catch {
            this.#fail();
        }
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
            renderMarkdown(answer, this.answerMarkdown);
            this.#scroll();
        });
        this.eventSource.addEventListener('done', (event) => {
            // The full answer also covers deltas published before we subscribed
            const answer = this.#currentAnswer();
            this.#stopProgress();
            renderMarkdown(answer, JSON.parse(event.data).content);
            answer.classList.remove('chat__message--pending');
            this.answer = null;
            this.#setBusy(false);
            this.#scroll();
        });
        this.eventSource.addEventListener('error', (event) => {
            // Mercure "error" updates carry data; connection errors don't and are retried by EventSource
            if (event.data) {
                this.#fail();
            }
        });
    }

    #currentAnswer() {
        if (!this.answer) {
            this.answer = this.#append('assistant', '');
            this.answerMarkdown = '';
        }

        return this.answer;
    }

    #append(role, content) {
        const item = document.createElement('li');
        item.className = `chat__message chat__message--${role}`;
        item.textContent = content;
        this.messagesTarget.append(item);
        this.#scroll();

        return item;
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
                <span class="chat__spinner" aria-hidden="true"><span></span><span></span><span></span></span>
                <span class="chat__label"></span>
                <span class="chat__elapsed"></span>
            </p>
            <p class="chat__hint" hidden>La consultation du Livre des cas ou des annexes peut prendre une à deux minutes.</p>`;
        answer.replaceChildren(panel);

        const started = Date.now();
        this.progress = {
            panel,
            steps: panel.querySelector('.chat__steps'),
            label: panel.querySelector('.chat__label'),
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
            done.textContent = previous.replace(/…$/, '');
            this.progress.steps.append(done);
        }
        this.progress.label.textContent = label;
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
        answer.textContent = 'Désolé, la réponse n’a pas pu être générée. Veuillez réessayer.';
        answer.classList.remove('chat__message--pending');
        answer.classList.add('chat__message--error');
        this.answer = null;
        this.#setBusy(false);
    }

    #setBusy(busy) {
        this.submitTarget.disabled = busy;
        this.inputTarget.disabled = busy;
        if (!busy) {
            this.inputTarget.focus();
        }
    }

    #scroll() {
        this.messagesTarget.lastElementChild?.scrollIntoView({ block: 'end' });
    }
}
