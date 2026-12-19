function installStorefrontForm(form) {
    const summary = form.querySelector('[data-storefront-errors]');
    const list = form.querySelector('[data-storefront-error-list]');
    let submitting = false;

    const clearErrors = () => {
        summary.hidden = true;
        list.replaceChildren();
        form.querySelectorAll('[data-storefront-field-error]').forEach(node => node.remove());
        form.querySelectorAll('[data-storefront-invalid]').forEach(field => {
            field.removeAttribute('aria-invalid');
            field.removeAttribute('data-storefront-invalid');
        });
    };

    const showErrors = (errors, fallback) => {
        clearErrors();
        const entries = Object.entries(errors || {});
        if (!entries.length) entries.push(['', [fallback]]);
        for (const [name, messages] of entries) {
            const field = name ? form.elements.namedItem(name) : null;
            const element = field instanceof HTMLElement ? field : null;
            const message = (Array.isArray(messages) ? messages : [messages]).filter(Boolean).join(' ');
            if (!message) continue;
            const item = document.createElement('li');
            item.textContent = message;
            list.append(item);
            if (element && element.type !== 'hidden') {
                element.setAttribute('aria-invalid', 'true');
                element.dataset.storefrontInvalid = 'true';
                const container = element.closest('[data-file-upload]') || element.closest('[data-storefront-field]') || element.closest('div');
                if (container && container !== summary) {
                    const error = document.createElement('p');
                    error.dataset.storefrontFieldError = 'true';
                    error.className = 'mt-1 text-xs text-error';
                    error.textContent = message;
                    container.append(error);
                }
            }
        }
        summary.hidden = false;
        summary.focus({ preventScroll: true });
        summary.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    // Keep a local preview alongside each chosen file. No file is sent until submission.
    const previews = new Map();
    form.addEventListener('change', event => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file') return;
        const picker = input.closest('[data-file-upload]');
        if (!picker) return;
        const previous = previews.get(picker);
        if (previous) URL.revokeObjectURL(previous.url);
        picker.querySelector('[data-storefront-preview]')?.remove();
        const file = input.files?.[0];
        if (!file) {
            previews.delete(picker);
            return;
        }
        const url = URL.createObjectURL(file);
        const image = document.createElement('img');
        image.dataset.storefrontPreview = 'true';
        image.src = url;
        image.alt = 'پیش‌نمایش تصویر انتخاب‌شده';
        image.className = 'mt-2 h-24 w-24 rounded-lg border border-slate-200 object-cover';
        image.addEventListener('error', () => image.remove(), { once: true });
        picker.append(image);
        previews.set(picker, { url });
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submitting) return;
        submitting = true;
        clearErrors();
        const submitter = event.submitter;
        if (submitter) submitter.disabled = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (response.status === 422) {
                const data = await response.json();
                showErrors(data.errors, 'اطلاعات فرم را بررسی کنید.');
                return;
            }
            if (response.status === 419) {
                showErrors(null, 'نشست ورود منقضی شده است. پیش از بازکردن دوباره صفحه، اطلاعات واردشده را نگه دارید.');
                return;
            }
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Unexpected response');
            }
            const data = await response.json();
            if (!data.redirect) throw new Error('Missing redirect');
            const destination = new URL(data.redirect, window.location.href);
            if (destination.origin !== window.location.origin) throw new Error('Invalid redirect');
            window.location.assign(destination.href);
        } catch {
            showErrors(null, 'پاسخ ثبت درخواست دریافت نشد. پیش از تلاش دوباره، وضعیت درخواست را بررسی کنید.');
        } finally {
            submitting = false;
            if (submitter) submitter.disabled = false;
            form.removeAttribute('aria-busy');
        }
    });
}

document.querySelectorAll('[data-storefront-async]').forEach(installStorefrontForm);
