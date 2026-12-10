(() => {
    const shell = document.querySelector('.checkout-shell');
    if (!shell) return;

    const token = shell.dataset.token;
    const status = shell.dataset.status;
    const expiresAt = shell.dataset.expiresAt;

    // Provider tab switching
    const tabs = document.querySelectorAll('.provider-tab');
    const modeTag = document.getElementById('modeTag');
    const merchantNumber = document.getElementById('merchantNumber');
    const copyBtn = document.getElementById('copyNumberBtn');
    const instructionList = document.getElementById('instructionList');
    const providerInput = document.getElementById('providerInput');

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            tabs.forEach((t) => t.classList.remove('is-active'));
            tab.classList.add('is-active');

            const num = tab.dataset.number || '';
            modeTag.textContent = tab.dataset.mode || '';
            merchantNumber.textContent = num;
            copyBtn.setAttribute('data-copy', num);
            providerInput.value = tab.dataset.provider || '';

            const lines = (tab.dataset.instructions || '').split('\n').map((s) => s.trim()).filter(Boolean);
            instructionList.innerHTML = '';
            lines.forEach((line) => {
                const li = document.createElement('li');
                li.textContent = line;
                instructionList.appendChild(li);
            });
        });
    });

    // Customer payment submission
    const form = document.getElementById('verifyForm');
    if (form) {
        const errorBox = document.getElementById('formError');
        const submitBtn = document.getElementById('submitBtn');

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            errorBox.hidden = true;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Verifying...';

            const payload = {
                csrf_token: form.csrf_token.value,
                payment_token: form.payment_token.value,
                provider: form.provider.value,
                sender_number: form.sender_number.value,
                trx_id: form.trx_id.value,
            };

            try {
                const res = await fetch('/api/v1/payments/submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                const json = await res.json();
                if (!json.success) {
                    errorBox.textContent = json.message || 'Verification failed.';
                    errorBox.hidden = false;
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Confirm Payment';
                    return;
                }
                window.location.reload();
            } catch {
                errorBox.textContent = 'Network error. Please try again.';
                errorBox.hidden = false;
                submitBtn.disabled = false;
                submitBtn.textContent = 'Confirm Payment';
            }
        });
    }

    // Countdown & auto-polling while pending_verification
    if (status === 'pending_verification' && token) {
        const timerEl = document.getElementById('countdownTimer');
        const targetMs = expiresAt ? new Date(expiresAt.replace(' ', 'T')).getTime() : Date.now() + 1800000;

        const updateTimer = () => {
            if (!timerEl) return;
            const diff = Math.max(0, Math.floor((targetMs - Date.now()) / 1000));
            const mins = String(Math.floor(diff / 60)).padStart(2, '0');
            const secs = String(diff % 60).padStart(2, '0');
            timerEl.textContent = `${mins}:${secs}`;
            if (diff <= 0) {
                window.location.reload();
            }
        };

        updateTimer();
        setInterval(updateTimer, 1000);

        setInterval(async () => {
            try {
                const res = await fetch(`/api/v1/payments/status.php?token=${encodeURIComponent(token)}`);
                const json = await res.json();
                if (json.success && json.data && json.data.status !== 'pending_verification') {
                    window.location.reload();
                }
            } catch {
                // Silent retry on transient network errors
            }
        }, 4000);
    }
})();
