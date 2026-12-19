(() => {
    // Demo amount preset buttons
    const amountInput = document.getElementById('demoAmount');
    const presets = document.querySelectorAll('.preset-btn');

    presets.forEach((btn) => {
        btn.addEventListener('click', () => {
            presets.forEach((b) => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            if (amountInput) {
                amountInput.value = btn.dataset.amount || '10';
            }
        });
    });

    if (amountInput) {
        amountInput.addEventListener('input', () => {
            presets.forEach((b) => b.classList.toggle('is-active', b.dataset.amount === amountInput.value));
        });
    }

    // Launch live checkout demo
    const demoForm = document.getElementById('demoForm');
    if (demoForm) {
        const submitBtn = document.getElementById('demoSubmitBtn');
        const errorBox = document.getElementById('demoError');

        demoForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            errorBox.hidden = true;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Creating...';

            try {
                const res = await fetch('/api/v1/demo/create.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        csrf_token: demoForm.csrf_token.value,
                        amount: demoForm.amount.value,
                    }),
                });
                const json = await res.json();
                if (!json.success || !json.data?.checkout_url) {
                    errorBox.textContent = json.message || 'Could not create demo session.';
                    errorBox.hidden = false;
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Launch Demo Checkout';
                    return;
                }
                window.location.href = json.data.checkout_url;
            } catch {
                errorBox.textContent = 'Network error. Please try again.';
                errorBox.hidden = false;
                submitBtn.disabled = false;
                submitBtn.textContent = 'Launch Demo Checkout';
            }
        });
    }

    // 1-Hour Sandbox App Pairing generator
    const genSandboxBtn = document.getElementById('genSandboxBtn');
    const sandboxBox = document.getElementById('sandboxBox');
    const sandboxJsonEl = document.getElementById('sandboxJson');
    const copySandboxBtn = document.getElementById('copySandboxBtn');
    const sandboxTtl = document.getElementById('sandboxTtl');

    if (genSandboxBtn) {
        genSandboxBtn.addEventListener('click', async () => {
            const isRegen = !sandboxBox.hidden;
            genSandboxBtn.disabled = true;
            genSandboxBtn.textContent = 'Generating...';

            try {
                const res = await fetch('/api/v1/demo/sandbox.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        csrf_token: genSandboxBtn.dataset.csrf,
                        force_new: isRegen,
                    }),
                });
                const json = await res.json();
                if (!json.success || !json.data?.pairing_json) {
                    alert(json.message || 'Could not generate sandbox credentials.');
                    genSandboxBtn.disabled = false;
                    genSandboxBtn.textContent = isRegen ? 'Regenerate 1h Pairing JSON' : 'Get 1h App Pairing JSON';
                    return;
                }

                sandboxJsonEl.textContent = json.data.pairing_json;
                copySandboxBtn.setAttribute('data-copy', json.data.pairing_json);
                sandboxBox.hidden = false;
                if (sandboxTtl) sandboxTtl.textContent = '1h Active';
                genSandboxBtn.textContent = 'Regenerate 1h Pairing JSON';
            } catch {
                alert('Network error. Please try again.');
                genSandboxBtn.textContent = isRegen ? 'Regenerate 1h Pairing JSON' : 'Get 1h App Pairing JSON';
            } finally {
                genSandboxBtn.disabled = false;
            }
        });
    }

    // API integration snippet switcher
    const codeTabs = document.querySelectorAll('.code-tab');
    const codePanels = document.querySelectorAll('[data-code-panel]');
    const copySnippetBtn = document.getElementById('copySnippetBtn');

    codeTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const target = tab.dataset.tab;
            codeTabs.forEach((t) => t.classList.remove('is-active'));
            tab.classList.add('is-active');

            codePanels.forEach((panel) => {
                const active = panel.dataset.codePanel === target;
                panel.hidden = !active;
                if (active && copySnippetBtn) {
                    copySnippetBtn.setAttribute('data-copy', panel.textContent.trim());
                }
            });
        });
    });
})();
