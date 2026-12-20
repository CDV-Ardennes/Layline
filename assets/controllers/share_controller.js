import { Controller } from '@hotwired/stimulus';

/*
 * « Partager »: shares a read-only snapshot of the feuille by link (ShareController). A native modal <dialog>: the
 * warning first, then the link, « Copier le lien », « Partager… » (the share sheet of the phone, where it exists), the
 * expiry, and « Mettre à jour le partage » when the feuille has answers the link doesn't show yet.
 *
 * The link can't be withdrawn: only the deletion of the feuille ends it before it expires.
 */
export default class extends Controller {
    static targets = ['dialog', 'intro', 'shared', 'link', 'copy', 'native', 'expiry', 'update', 'updateText', 'status'];
    static values = {
        url: String,
        token: String,
        loginUrl: String,
        title: String,
        link: String,
        expiresAt: String,
        stale: Boolean,
    };

    connect() {
        this.nativeTarget.hidden = typeof navigator.share !== 'function';
        this.#render();
    }

    open() {
        this.statusTarget.textContent = '';
        this.#render();
        this.dialogTarget.showModal();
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

    // a new answer in this page: offered once the feuille has one, and not shown by the link yet
    answered() {
        this.element.hidden = false;
        if (this.linkValue) {
            this.staleValue = true;
            this.#render();
        }
    }

    create(event) {
        this.#send('POST', event.currentTarget);
    }

    update(event) {
        this.#send('PUT', event.currentTarget);
    }

    select() {
        this.linkTarget.select();
    }

    async copy() {
        try {
            await navigator.clipboard.writeText(this.linkValue);
            this.copyTarget.textContent = 'Lien copié';
            clearTimeout(this.copied);
            this.copied = setTimeout(() => {
                this.copyTarget.textContent = 'Copier le lien';
            }, 2000);
        } catch {
            // no clipboard (an insecure page, a refusal): the link is selected, to copy by hand
            this.linkTarget.focus();
            this.linkTarget.select();
        }
    }

    async nativeShare() {
        try {
            await navigator.share({ title: this.titleValue ? `${this.titleValue} · Layline` : 'Layline', url: this.linkValue });
        } catch {
            // closed without sharing
        }
    }

    async #send(method, button) {
        button.disabled = true;
        this.statusTarget.textContent = '';
        this.statusTarget.classList.remove('is-failed');
        try {
            const response = await fetch(this.urlValue, {
                method,
                headers: { Accept: 'application/json', 'X-CSRF-Token': this.tokenValue, 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (401 === response.status) {
                // the session has expired: back to this feuille once logged in
                window.location.assign(`${this.loginUrlValue}?${new URLSearchParams({ _target_path: window.location.pathname })}`);
                return;
            }
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            const { url, expiresAt, expired, behind } = await response.json();
            this.linkValue = url;
            this.expiresAtValue = expiresAt;
            this.staleValue = expired || behind;
            this.#render();
            this.statusTarget.textContent = 'PUT' === method ? 'Le partage est à jour.' : 'Le lien est prêt.';
        } catch {
            this.statusTarget.classList.add('is-failed');
            this.statusTarget.textContent = 'PUT' === method
                ? 'Le partage n’a pas pu être mis à jour. Réessayez.'
                : 'Le lien n’a pas pu être créé. Réessayez.';
        } finally {
            button.disabled = false;
        }
    }

    #render() {
        const shared = this.linkValue !== '';
        this.introTarget.hidden = shared;
        this.sharedTarget.hidden = !shared;
        if (!shared) {
            return;
        }
        this.linkTarget.value = this.linkValue;
        const expiresAt = new Date(this.expiresAtValue);
        const expired = expiresAt <= new Date();
        const date = expiresAt.toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Europe/Paris' });
        this.expiryTarget.textContent = expired ? `Le partage a expiré le ${date}.` : `Le lien expire le ${date}.`;
        this.updateTarget.hidden = !(this.staleValue || expired);
        this.updateTextTarget.textContent = expired
            ? 'Mettez à jour le partage pour rouvrir le même lien pendant 30 jours.'
            : 'La feuille a de nouvelles réponses depuis le partage : le lien ne les montre pas encore.';
    }
}
