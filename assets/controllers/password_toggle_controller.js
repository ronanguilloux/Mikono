import { Controller } from '@hotwired/stimulus';

/**
 * Flips a password field between hidden and plain text — the ordinary "show
 * what I am typing" affordance, worth having on a phone keyboard.
 *
 * It never reveals a stored password: every PasswordType in the app is an
 * unmapped field the person is typing right now (UserFormType's new password,
 * the portal's sign-up and change-password forms). The stored one is a hash
 * and no screen knows it.
 */
export default class extends Controller {
    static targets = ['input', 'label'];

    toggle(event) {
        const shown = this.inputTarget.type === 'text';

        this.inputTarget.type = shown ? 'password' : 'text';
        this.labelTarget.textContent = shown ? 'Show' : 'Hide';
        event.currentTarget.setAttribute('aria-pressed', String(!shown));
    }
}
