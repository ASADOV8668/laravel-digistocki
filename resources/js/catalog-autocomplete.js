window.catalogAutocomplete = () => ({
    options: [],
    controller: null,

    async suggest(input) {
        this.controller?.abort();
        this.options = [];
        if (input.value.trim().length < 2) return;

        const controller = new AbortController();
        this.controller = controller;
        const url = new URL(input.form.action);
        url.search = new URLSearchParams(new FormData(input.form));

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (response.ok && this.controller === controller) this.options = await response.json();
        } catch (error) {
            if (error.name !== 'AbortError') this.options = [];
        }
    },

    choose(option, input) {
        this.controller?.abort();
        input.value = option.value;
        this.options = [];
        input.form.requestSubmit();
    },
});
