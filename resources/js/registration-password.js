export function registrationPasswordErrors(password, confirmation, required) {
    if (!required && !password && !confirmation) return {};

    const errors = {};
    if (!password || Array.from(password).length < 8) {
        errors.password = 'رمز عبور باید حداقل ۸ کاراکتر باشد.';
    }
    if (!confirmation || password !== confirmation) {
        errors.confirmation = 'تکرار رمز عبور صحیح نیست.';
    }
    return errors;
}

document.querySelectorAll('[data-registration-password]').forEach(form => {
    const password = form.elements.password;
    const confirmation = form.elements.password_confirmation;
    const passwordError = form.querySelector('#registration-password-error');
    const confirmationError = form.querySelector('#registration-password-confirmation-error');
    let passwordTouched = false;
    let confirmationTouched = false;

    const show = (field, message, visible, element) => {
        const displayed = visible && Boolean(message);
        element.textContent = displayed ? message : '';
        element.hidden = !displayed;
        if (displayed) field.setAttribute('aria-invalid', 'true');
        else field.removeAttribute('aria-invalid');
    };
    const validate = () => {
        const errors = registrationPasswordErrors(password.value, confirmation.value, password.required);
        show(password, errors.password, passwordTouched, passwordError);
        show(confirmation, errors.confirmation, confirmationTouched, confirmationError);
        return errors;
    };

    password.addEventListener('input', () => { passwordTouched = true; validate(); });
    confirmation.addEventListener('input', () => { confirmationTouched = true; validate(); });
    password.addEventListener('blur', () => { passwordTouched = true; validate(); });
    confirmation.addEventListener('blur', () => { confirmationTouched = true; validate(); });
    form.addEventListener('submit', event => {
        passwordTouched = confirmationTouched = true;
        const errors = validate();
        if (errors.password || errors.confirmation) {
            event.preventDefault();
            (errors.password ? password : confirmation).focus({ preventScroll: true });
        }
    });
});
