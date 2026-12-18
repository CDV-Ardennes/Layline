import { Controller } from '@hotwired/stimulus';

// the answer offered by every question, as the server and the prompt know it (App\Domain\Model\Question::DONT_KNOW)
export const DONT_KNOW = 'Je ne sais pas';

/*
 * A question card: the questions the assistant needs answered, one at a time, sent together in one message.
 *
 * The questions are written by the model: their text only ever goes through textContent.
 * Sends "questions:answered" with { answers, generateNow }: one answer per question, null when left unanswered.
 */
export default class extends Controller {
    static values = {
        // App\Domain\Model\QuestionSet::toArray(): { questions: [{ label, hint, kind, choices, default }], canGenerate }
        set: Object,
        // the card has just arrived: the focus moves to its first question
        focus: Boolean,
        // the answers are being sent
        busy: Boolean,
    };

    connect() {
        this.questions = this.setValue.questions ?? [];
        this.states = this.questions.map(() => ({ choice: null, checked: [], other: '', otherOpen: false, text: '', dontKnow: false }));
        this.index = 0;
        this.element.classList.add('card');
        this.#render(this.focusValue);
    }

    busyValueChanged() {
        this.element.querySelectorAll('button, input, textarea').forEach((control) => {
            control.disabled = this.busyValue;
        });
        this.element.setAttribute('aria-busy', this.busyValue ? 'true' : 'false');
    }

    // Précédent
    previous() {
        this.#save();
        if (this.index > 0) {
            this.index--;
            this.#render(true);
        }
    }

    // Suivant
    next() {
        this.#save();
        if (this.#answer(this.index) === null) {
            this.#warn('Choisissez une réponse, ou « Je ne sais pas ».');

            return;
        }
        this.#go(this.index + 1);
    }

    // Envoyer, on the last question: every question needs an answer
    send() {
        this.#save();
        const missing = this.questions.findIndex((_, index) => this.#answer(index) === null);
        if (missing !== -1) {
            this.index = missing;
            this.#render(true);
            this.#warn('Cette question n’a pas encore de réponse : choisissez-en une, ou « Je ne sais pas ».');

            return;
        }
        this.#submit(false);
    }

    // Générer maintenant: the document is drafted with the answers given so far
    generate() {
        this.#save();
        this.#submit(true);
    }

    #submit(generateNow) {
        const answers = this.questions.map((_, index) => this.#answer(index));
        this.busyValue = true;
        this.dispatch('answered', { detail: { answers, generateNow } });
    }

    // the answer to a question as sent: a choice, the checked choices, the text, « Je ne sais pas », or null
    #answer(index) {
        const question = this.questions[index];
        const state = this.states[index];
        if (state.dontKnow) {
            return DONT_KNOW;
        }
        const other = state.otherOpen ? state.other.trim() : '';
        if (question.kind === 'choix') {
            return other || state.choice;
        }
        if (question.kind === 'choix-multiples') {
            const values = [...question.choices.filter((choice) => state.checked.includes(choice)), ...(other ? [other] : [])];

            return values.length > 0 ? values.join(', ') : null;
        }

        return state.text.trim() || null;
    }

    #go(index) {
        if (index >= this.questions.length) {
            // the last question is answered: Envoyer is next
            this.#render(false);
            this.element.querySelector('.card__send')?.focus();

            return;
        }
        this.index = index;
        this.#render(true);
    }

    // keeps what was typed or checked on the current question before leaving it
    #save() {
        const state = this.states[this.index];
        const other = this.element.querySelector('.card__other input');
        if (other) {
            state.other = other.value;
        }
        const text = this.element.querySelector('.card__text');
        if (text) {
            state.text = text.value;
        }
        const checks = [...this.element.querySelectorAll('.card__checks input[type="checkbox"]:checked')];
        if (this.questions[this.index].kind === 'choix-multiples') {
            state.checked = checks.map((check) => check.value);
        }
    }

    #warn(message) {
        const warning = this.element.querySelector('.card__warning');
        warning.textContent = message;
        warning.hidden = false;
    }

    #render(focus) {
        const question = this.questions[this.index];
        const state = this.states[this.index];
        const last = this.index === this.questions.length - 1;
        const id = `${this.element.id || 'card'}-q${this.index}`;

        const progress = element('p', 'card__progress');
        progress.append(`Question ${this.index + 1} / ${this.questions.length}`);
        const bar = element('span', 'card__bar');
        bar.style.setProperty('--done', `${((this.index + 1) / this.questions.length) * 100}%`);
        bar.setAttribute('aria-hidden', 'true');
        progress.append(bar);

        const label = element('h3', 'card__label', question.label);
        label.id = `${id}-label`;
        label.tabIndex = -1;
        const parts = [progress, label];
        if (question.hint) {
            parts.push(element('p', 'card__hint', question.hint));
        }

        if (question.kind === 'choix') {
            parts.push(this.#choices(question, state, last));
        } else if (question.kind === 'choix-multiples') {
            parts.push(this.#checks(question, state, label.id));
        } else {
            parts.push(this.#text(state, label.id));
        }
        if (question.kind !== 'texte') {
            parts.push(this.#other(question, state, label.id));
        }

        const dontKnow = button(DONT_KNOW, 'card__dont-know', () => {
            this.#save();
            state.dontKnow = true;
            state.choice = null;
            this.#go(this.index + 1);
        });
        dontKnow.setAttribute('aria-pressed', state.dontKnow ? 'true' : 'false');
        parts.push(dontKnow);

        const warning = element('p', 'card__warning');
        warning.setAttribute('role', 'alert');
        warning.hidden = true;
        parts.push(warning);

        const nav = element('div', 'card__nav');
        const previous = button('Précédent', 'card__previous', () => this.previous());
        previous.hidden = this.index === 0;
        nav.append(previous);
        nav.append(last ? button('Envoyer', 'card__send', () => this.send()) : button('Suivant', 'card__next', () => this.next()));
        parts.push(nav);

        if (this.setValue.canGenerate) {
            const generate = button('Générer maintenant', 'card__generate', () => this.generate());
            parts.push(generate, element('p', 'card__generate-hint', 'Ce qui n’a pas de réponse restera « [À COMPLÉTER] ».'));
        }

        this.element.setAttribute('aria-label', 'Questions de Layline');
        this.element.replaceChildren(...parts);
        this.busyValueChanged();
        if (focus) {
            label.focus({ preventScroll: true });
            this.element.scrollIntoView({ block: 'nearest' });
        }
    }

    // one choice: one large button per answer; a tap records it and moves on
    #choices(question, state, last) {
        const list = element('div', 'card__choices');
        list.setAttribute('role', 'group');
        question.choices.forEach((choice) => {
            const option = button(choice, 'card__choice', () => {
                state.choice = choice;
                state.dontKnow = false;
                state.otherOpen = false;
                if (last) {
                    // the answer stays visible, selected, before it is sent
                    this.#render(false);
                    this.element.querySelector('.card__send')?.focus();
                } else {
                    this.#go(this.index + 1);
                }
            });
            if (choice === question.default) {
                option.append(element('span', 'card__default', ' (par défaut)'));
            }
            option.setAttribute('aria-pressed', !state.dontKnow && !state.otherOpen && state.choice === choice ? 'true' : 'false');
            list.append(option);
        });

        return list;
    }

    // several choices: checkboxes, then Suivant
    #checks(question, state, labelledBy) {
        const list = element('div', 'card__checks');
        list.setAttribute('role', 'group');
        list.setAttribute('aria-labelledby', labelledBy);
        question.choices.forEach((choice) => {
            const label = element('label', 'card__check');
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.value = choice;
            input.checked = !state.dontKnow && state.checked.includes(choice);
            input.addEventListener('change', () => {
                state.dontKnow = false;
            });
            label.append(input, element('span', null, choice));
            if (choice === question.default) {
                label.append(element('span', 'card__default', ' (par défaut)'));
            }
            list.append(label);
        });

        return list;
    }

    // free text: Enter moves on
    #text(state, labelledBy) {
        const input = document.createElement('textarea');
        input.className = 'card__text';
        input.rows = 1;
        input.maxLength = 500;
        input.value = state.dontKnow ? '' : state.text;
        input.setAttribute('aria-labelledby', labelledBy);
        input.addEventListener('input', () => {
            state.dontKnow = false;
        });
        input.addEventListener('keydown', (event) => this.#enter(event));

        const field = element('div', 'card__field');
        field.append(input);

        return field;
    }

    // « Autre… »: a free answer, since the chat input waits while the card is open
    #other(question, state, labelledBy) {
        const wrapper = element('div', 'card__other');
        const toggle = button('Autre…', 'card__other-toggle', () => {
            this.#save();
            state.otherOpen = !state.otherOpen;
            state.dontKnow = false;
            this.#render(false);
            this.element.querySelector(state.otherOpen ? '.card__other input' : '.card__other-toggle')?.focus();
        });
        toggle.setAttribute('aria-expanded', state.otherOpen ? 'true' : 'false');
        wrapper.append(toggle);
        if (state.otherOpen) {
            const input = document.createElement('input');
            input.type = 'text';
            input.maxLength = 500;
            input.value = state.other;
            input.setAttribute('aria-labelledby', labelledBy);
            input.placeholder = question.kind === 'choix' ? 'Votre réponse' : 'Une autre réponse';
            input.addEventListener('keydown', (event) => this.#enter(event));
            wrapper.append(input);
        }

        return wrapper;
    }

    #enter(event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            this.index === this.questions.length - 1 ? this.send() : this.next();
        }
    }
}

function element(tag, className, text = null) {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== null) {
        node.textContent = text;
    }

    return node;
}

function button(text, className, onClick) {
    const node = element('button', className, text);
    node.type = 'button';
    node.addEventListener('click', onClick);

    return node;
}
