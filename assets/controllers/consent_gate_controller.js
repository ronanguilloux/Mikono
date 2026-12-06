import { Controller } from '@hotwired/stimulus';

/*
 * Gender and emergency contacts can only be filled in once the volunteer has
 * agreed to the sensitive-data consent (DPA s.49(1), ADR 0052). This greys
 * the fields out while the box is unticked; the server applies the same rule
 * whatever the browser sends, and clears both when consent is withdrawn.
 */
export default class extends Controller {
    static targets = ['field'];

    connect() {
        // Found by name: the theme's checkbox row draws no row attributes, so
        // a Stimulus target on it would never reach the page.
        this.checkbox = this.element.querySelector('input[type="checkbox"][name$="[sensitiveDataConsent]"]');
        this.checkbox?.addEventListener('change', this.sync);
        this.sync();
    }

    disconnect() {
        this.checkbox?.removeEventListener('change', this.sync);
    }

    sync = () => {
        const allowed = this.checkbox?.checked ?? true;
        this.fieldTargets.forEach((row) => {
            row.classList.toggle('opacity-50', !allowed);
            row.querySelectorAll('input, select, textarea').forEach((input) => {
                input.disabled = !allowed;
            });
        });
    };
}
