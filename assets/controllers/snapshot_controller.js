import { Controller } from '@hotwired/stimulus';
import { renderMarkdown, showReferences } from '../markdown.js';

/*
 * A shared feuille, read without a login (share/show.html.twig): renders its answers like the chat does, with the
 * references marked but opening nothing, and the course diagrams fetched with the token of the link. Nothing is sent.
 */
export default class extends Controller {
    static values = {
        // the references that exist, embedded in the page: GET /references needs a login
        references: Object,
        share: String,
    };

    connect() {
        this.element.querySelectorAll('.entry--assistant:not(.entry--questions)').forEach((entry) => {
            const body = entry.querySelector('.entry__body');
            renderMarkdown(body, body.textContent, [], this.referencesValue, { share: this.shareValue });
            showReferences(entry, this.referencesValue, { interactive: false });
        });
    }
}
