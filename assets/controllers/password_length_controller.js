import { Controller } from '@hotwired/stimulus';

/*
 * A live "n / 15 characters" count under a new-password box (ADR 0052).
 * Length is the only rule, so it is the only thing shown: no strength meter,
 * which would need a dictionary too heavy for a phone on a slow line, and no
 * character-class checklist, which NIST SP 800-63B rev. 4 rules out.
 *
 * The server enforces the same minimum; without JavaScript the help text
 * still says it.
 */
export default class extends Controller {
    static targets = ['input'];
    static values = { min: Number };

    connect() {
        this.counter = document.createElement('p');
        this.counter.className = 'mt-1 text-xs text-slate-500';
        this.counter.setAttribute('aria-live', 'polite');
        // Below the Show/Hide wrapper the form theme draws, not inside it.
        (this.inputTarget.closest('.relative') ?? this.inputTarget).after(this.counter);
        this.update();
    }

    disconnect() {
        this.counter?.remove();
    }

    update() {
        // Counts characters as a person sees them, emoji included.
        const length = [...this.inputTarget.value].length;
        const enough = length >= this.minValue;
        this.counter.textContent = enough
            ? `✓ ${length} characters, long enough`
            : `${length} / ${this.minValue} characters`;
        this.counter.className = `mt-1 text-xs ${enough ? 'text-green-700' : 'text-slate-500'}`;
    }
}
