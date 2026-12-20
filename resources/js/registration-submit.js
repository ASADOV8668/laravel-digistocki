document.querySelectorAll('[data-registration-submit]').forEach(form => {
    const feedback = form.querySelector('[data-registration-errors]');
    const submit = form.querySelector('[type="submit"]') || form.querySelector('button:not([type])');
    let sending = false;

    form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        if (sending) return;

        sending = true;
        if (submit) submit.disabled = true;
        feedback.hidden = true;
        feedback.textContent = '';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();
            if (response.ok && data.redirect) {
                window.location.assign(data.redirect);
                return;
            }
            const messages = Object.values(data.errors || {}).flat();
            feedback.textContent = messages.join(' ') || 'ثبت‌نام انجام نشد؛ لطفاً دوباره تلاش کنید.';
            feedback.hidden = false;
        } catch {
            feedback.textContent = 'ارتباط با سرور برقرار نشد؛ لطفاً دوباره تلاش کنید.';
            feedback.hidden = false;
        } finally {
            sending = false;
            if (submit) submit.disabled = false;
        }
    });
});
