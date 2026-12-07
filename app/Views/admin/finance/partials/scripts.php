<script>
// Copy buttons: [data-copy] holds the text; works on HTTP fallbacks and mobile (iOS needs a real selection).
(() => {
    async function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return;
        }
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        area.setSelectionRange(0, text.length);
        document.execCommand('copy');
        area.remove();
    }

    document.addEventListener('click', async e => {
        const btn = e.target.closest('[data-copy]');
        if (!btn || !btn.dataset.copy) return;

        const label = btn.querySelector('[data-copy-label]') || btn;
        const original = label.dataset.original || label.textContent;
        label.dataset.original = original;

        try {
            await copyText(btn.dataset.copy);
            label.textContent = btn.dataset.copyDone || 'Copiado!';
        } catch (err) {
            label.textContent = 'Não foi possível copiar';
        }
        setTimeout(() => { label.textContent = original; }, 2500);
    });

    // Admin write-off: asks the reason, then confirms (the charge stays in the history as cancelled).
    document.addEventListener('submit', e => {
        const form = e.target.closest('[data-cancel-charge]');
        if (!form) return;

        const reason = prompt(`Motivo do cancelamento de "${form.dataset.cancelCharge}":`);
        if (reason === null || reason.trim() === '') {
            e.preventDefault();
            return;
        }
        if (!confirm(`Esta ação é irreversível e não poderá ser desfeita. Você tem certeza que deseja cancelar a cobrança "${form.dataset.cancelCharge}"?\n\nEla deixa de ser devida pelo dojo e fica no histórico como cancelada.`)) {
            e.preventDefault();
            return;
        }
        form.querySelector('[name="reason"]').value = reason.trim();
    });
    // Admin manual settlement: asks how it was paid, then confirms.
    document.addEventListener('submit', e => {
        const form = e.target.closest('[data-settle-charge]');
        if (!form) return;

        const notes = prompt(`Como "${form.dataset.settleCharge}" foi pago? (ex.: dinheiro, depósito em 05/12)`);
        if (notes === null || notes.trim() === '') {
            e.preventDefault();
            return;
        }
        if (!confirm(`Dar baixa em "${form.dataset.settleCharge}" sem comprovante? Ela será marcada como paga e a observação fica registrada.`)) {
            e.preventDefault();
            return;
        }
        form.querySelector('[name="notes"]').value = notes.trim();
    });
})();
</script>
