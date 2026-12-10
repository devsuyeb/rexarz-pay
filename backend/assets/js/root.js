document.addEventListener('click', (event) => {
    const copyBtn = event.target.closest('[data-copy]');
    if (!copyBtn) return;

    const text = copyBtn.getAttribute('data-copy');
    if (!text) return;

    navigator.clipboard.writeText(text).then(() => {
        const original = copyBtn.textContent;
        copyBtn.textContent = 'Copied';
        setTimeout(() => {
            copyBtn.textContent = original;
        }, 1500);
    });
});
