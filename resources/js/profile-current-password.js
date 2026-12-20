document.querySelectorAll('[data-manual-current-password]').forEach(input => {
    input.value = '';
    input.readOnly = true;

    const enableManualEntry = () => {
        if (input.readOnly) {
            input.value = '';
            input.readOnly = false;
        }
    };
    input.addEventListener('pointerdown', enableManualEntry);
    input.addEventListener('keydown', event => {
        if (event.key.length === 1 || event.key === 'Backspace' || event.key === 'Delete') {
            enableManualEntry();
        }
    });
});
