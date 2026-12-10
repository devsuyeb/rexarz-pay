(() => {
    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('[data-admin-action]');
        if (!btn) return;

        const action = btn.dataset.adminAction;
        const paymentId = btn.dataset.paymentId;
        const csrf = btn.dataset.csrf;

        if (action === 'reject_payment' && !confirm('Reject this payment?')) {
            return;
        }

        btn.disabled = true;
        try {
            const res = await fetch('/admin/api/action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action, payment_id: paymentId, csrf_token: csrf }),
            });
            const json = await res.json();
            if (!json.success) {
                alert(json.message || 'Action failed.');
                btn.disabled = false;
                return;
            }
            window.location.reload();
        } catch {
            alert('Network error.');
            btn.disabled = false;
        }
    });
})();
