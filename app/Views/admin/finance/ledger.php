<?php
/**
 * Dojo ledger. Sensei: the own dojo. Admin: any dojo (?dojo=ID), with write-off and pay-on-behalf.
 *
 * @var int $dojoId @var string $dojoName @var array $tabs @var string $tab @var string $statusKey
 * @var array $charges @var array $payments @var array $totals @var array $tabTotals @var array|null $pix
 */
use Domain\Finance\ChargeStatus;
use Domain\Finance\PaymentStatus;
use Helpers\Auth;
use Helpers\Csrf;
use Helpers\Format;

require_once __DIR__ . '/../layout/header.php';

$isAdmin = Auth::isAdmin();
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$url = static function (array $params) use ($isAdmin, $dojoId): string {
    $query = ($isAdmin ? ['dojo' => $dojoId] : []) + $params;
    return '/fgkirs-admin/finance?' . http_build_query($query);
};
$currentUrl = $url(['tab' => $tab, 'status' => $statusKey]);

$statusPills = ['open' => 'Em aberto', 'paid' => 'Pagos', 'cancelled' => 'Cancelados', 'all' => 'Todos'];
$pendingCount = count(array_filter($charges, fn ($c) => $c['status'] === ChargeStatus::PENDING));
?>

<div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-3">
    <div>
        <?php if ($isAdmin): ?>
            <a href="/fgkirs-admin/finance" class="text-sm text-red-700 hover:underline">← Financeiro de todos os dojos</a>
        <?php endif; ?>
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Financeiro</h1>
        <p class="text-sm text-slate-500 mt-1">
            <strong class="text-slate-700"><?= $e($dojoName) ?></strong> · o que o dojo deve à Federação e os pagamentos enviados.
        </p>
    </div>
    <?php if ($isAdmin): ?>
        <a href="/fgkirs-admin/finance/settings" title="Configurações do Financeiro" aria-label="Configurações do Financeiro"
            class="w-10 h-10 inline-flex items-center justify-center rounded-lg bg-white shadow-sm text-slate-600 hover:text-red-700">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
        </a>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/summary_cards.php'; ?>
<?php require __DIR__ . '/partials/pix_key.php'; ?>

<!-- Tabs -->
<div class="border-b border-slate-300 mb-4 overflow-x-auto">
    <nav class="flex gap-1 min-w-max" aria-label="Classificação das contas">
        <?php foreach ($tabs + ['payments' => 'Pagamentos enviados'] as $key => $label): ?>
            <?php $active = $key === $tab; ?>
            <a href="<?= $e($url(['tab' => $key])) ?>"
                class="px-4 py-2.5 text-sm font-semibold border-b-2 -mb-px transition <?= $active ? 'border-red-700 text-red-700' : 'border-transparent text-slate-500 hover:text-slate-800' ?>"
                <?= $active ? 'aria-current="page"' : '' ?>><?= $e($label) ?></a>
        <?php endforeach; ?>
    </nav>
</div>

<?php if ($tab === 'payments'): ?>

    <?php if ($payments === []): ?>
        <div class="bg-white rounded-xl shadow-sm p-10 text-center text-slate-500">Nenhum pagamento enviado ainda.</div>
    <?php else: ?>
        <div class="bg-white rounded-xl shadow-sm divide-y divide-slate-100">
            <?php foreach ($payments as $p): ?>
                <div class="flex items-center gap-4 px-5 py-4">
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold text-slate-900">Pagamento #<?= (int) $p['id'] ?> · <?= Format::plural((int) $p['charges_count'], 'item', 'itens') ?></p>
                        <p class="text-xs text-slate-500">Enviado em <?= date('d/m/Y H:i', strtotime($p['submitted_at'])) ?><?= $p['submitted_by_name'] ? ' por ' . $e($p['submitted_by_name']) : '' ?></p>
                        <?php if ($p['status'] === PaymentStatus::REJECTED && $p['review_notes']): ?>
                            <p class="text-xs text-red-700 mt-1">Motivo da recusa: <?= $e($p['review_notes']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="font-bold text-slate-900"><?= Format::money((float) $p['amount']) ?></p>
                        <span class="inline-block text-xs font-semibold px-2 py-0.5 rounded-full <?= PaymentStatus::badge($p['status']) ?>"><?= $e(PaymentStatus::label($p['status'])) ?></span>
                    </div>
                    <a href="/fgkirs-admin/finance/payments/<?= (int) $p['id'] ?>" title="Ver pagamento" aria-label="Ver pagamento #<?= (int) $p['id'] ?>"
                        class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-blue-600 hover:bg-blue-50 shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php else: ?>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <div class="flex flex-wrap gap-2">
            <?php foreach ($statusPills as $key => $label): ?>
                <a href="<?= $e($url(['tab' => $tab, 'status' => $key])) ?>"
                    class="px-3 py-1.5 rounded-full text-xs font-semibold transition <?= $key === $statusKey ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 hover:bg-slate-200' ?>"><?= $e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <p class="text-xs text-slate-500">
            Nesta aba: <strong class="text-amber-700"><?= Format::money((float) ($tabTotals['pending']['total'] ?? 0)) ?></strong> em aberto ·
            <strong class="text-green-700"><?= Format::money((float) ($tabTotals['paid']['total'] ?? 0)) ?></strong> pagos
        </p>
    </div>

    <?php if ($charges === []): ?>
        <div class="bg-white rounded-xl shadow-sm p-10 text-center text-slate-500">
            <?= $statusKey === 'open' ? 'Nada em aberto nesta aba. Tudo em dia!' : 'Nenhum item encontrado com este filtro.' ?>
        </div>
    <?php else: ?>
        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            <?php if ($pendingCount > 0): ?>
                <label class="flex items-center gap-3 px-5 py-3 bg-slate-50 border-b border-slate-200 text-sm font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" id="selectAll" class="w-5 h-5 accent-red-700">
                    Selecionar todos em aberto (<?= $pendingCount ?>)
                </label>
            <?php endif; ?>

            <ul class="divide-y divide-slate-100">
                <?php foreach ($charges as $c): ?>
                    <?php $pending = $c['status'] === ChargeStatus::PENDING; ?>
                    <li class="flex items-start sm:items-center gap-3 px-5 py-3.5 <?= $pending ? 'hover:bg-amber-50/40' : '' ?>">
                        <div class="w-5 pt-0.5 sm:pt-0 shrink-0">
                            <?php if ($pending): ?>
                                <input type="checkbox" class="w-5 h-5 accent-red-700" data-charge
                                    value="<?= (int) $c['id'] ?>" data-amount="<?= $e($c['amount']) ?>"
                                    aria-label="Selecionar <?= $e($c['description']) ?>">
                            <?php endif; ?>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-medium text-slate-900 break-words"><?= $e($c['description']) ?></p>
                            <p class="text-xs text-slate-500 mt-0.5">
                                <?= date('d/m/Y', strtotime($c['created_at'])) ?>
                                <?php if ((float) $c['cbki_amount'] > 0): ?>
                                    · FGKIRS <?= Format::money((float) $c['fgkirs_amount']) ?> + CBKI <?= Format::money((float) $c['cbki_amount']) ?>
                                <?php endif; ?>
                                <?php if ($c['status'] === ChargeStatus::CANCELLED && $c['cancel_reason']): ?>
                                    · <?= $e($c['cancel_reason']) ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="font-bold text-slate-900 <?= $c['status'] === ChargeStatus::CANCELLED ? 'line-through text-slate-400' : '' ?>"><?= Format::money((float) $c['amount']) ?></p>
                            <span class="inline-block text-xs font-semibold px-2 py-0.5 rounded-full <?= ChargeStatus::badge($c['status']) ?>"><?= $e(ChargeStatus::label($c['status'])) ?></span>
                        </div>
                        <div class="flex items-center gap-0.5 shrink-0">
                            <?php if ($c['certificate_id']): ?>
                                <a href="/fgkirs-admin/certificates/<?= (int) $c['certificate_id'] ?>" target="_blank" rel="noopener"
                                    title="Abrir certificado" aria-label="Abrir certificado"
                                    class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-blue-600 hover:bg-blue-50">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                </a>
                            <?php endif; ?>
                            <?php if ($c['last_payment_id'] && $c['status'] !== ChargeStatus::PENDING): ?>
                                <a href="/fgkirs-admin/finance/payments/<?= (int) $c['last_payment_id'] ?>"
                                    title="Ver pagamento e comprovante" aria-label="Ver pagamento e comprovante"
                                    class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                </a>
                            <?php endif; ?>
                            <?php if ($isAdmin && $pending): ?>
                                <form method="POST" action="/fgkirs-admin/finance/charges/<?= (int) $c['id'] ?>/settle" data-settle-charge="<?= $e($c['description']) ?>">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="notes" value="">
                                    <input type="hidden" name="back" value="<?= $e($currentUrl) ?>">
                                    <button type="submit" title="Dar baixa manual (pago sem comprovante)" aria-label="Dar baixa manual"
                                        class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-green-600 hover:bg-green-50">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($isAdmin && $pending): ?>
                                <form method="POST" action="/fgkirs-admin/finance/charges/<?= (int) $c['id'] ?>/cancel" data-cancel-charge="<?= $e($c['description']) ?>">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="reason" value="">
                                    <input type="hidden" name="back" value="<?= $e($currentUrl) ?>">
                                    <button type="submit" title="Cancelar cobrança" aria-label="Cancelar cobrança"
                                        class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-red-600 hover:bg-red-50">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php if (count($charges) >= 500): ?>
            <p class="text-xs text-slate-500 mt-2">Mostrando os 500 itens mais recentes.</p>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Selection bar -->
    <div id="payBar" class="hidden fixed bottom-0 inset-x-0 lg:left-64 z-30 bg-slate-900 text-white shadow-2xl">
        <div class="max-w-5xl mx-auto px-5 py-3 flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
            <p class="flex-1 text-sm">
                <span id="payCount">0 itens</span> selecionados ·
                <strong class="text-lg" id="payTotal">R$ 0,00</strong>
            </p>
            <button type="button" id="payOpen" class="bg-rs-red hover:bg-red-700 text-white font-semibold px-6 py-2.5 rounded-lg transition">
                Pagar selecionados
            </button>
        </div>
    </div>
    <div class="h-20" aria-hidden="true"></div>

    <!-- Payment modal -->
    <div id="payModal" class="hidden fixed inset-0 z-[60] bg-slate-900/60 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="payTitle">
        <div class="min-h-full flex items-start sm:items-center justify-center p-4">
            <form id="payForm" class="bg-white rounded-xl shadow-xl w-full max-w-2xl" enctype="multipart/form-data">
                <div class="flex items-start justify-between gap-4 px-6 pt-5">
                    <div>
                        <h2 id="payTitle" class="text-xl font-bold text-slate-900">Pagar itens selecionados</h2>
                        <p class="text-sm text-slate-500 mt-0.5"><span id="payModalCount"></span> · <?= $e($dojoName) ?></p>
                    </div>
                    <button type="button" data-pay-close class="text-slate-400 hover:text-slate-700 text-2xl leading-none" aria-label="Fechar">&times;</button>
                </div>

                <div class="px-6 py-4 space-y-5">
                    <div id="payError" class="hidden rounded-lg bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm" role="alert"></div>

                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-4">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total a pagar</p>
                        <p class="text-3xl font-bold text-slate-900" id="payModalTotal">—</p>
                    </div>

                    <div id="payPix" class="hidden">
                        <p class="text-sm font-semibold text-slate-800 mb-2">1. Pague com Pix</p>
                        <div class="flex flex-col sm:flex-row gap-4 items-center">
                            <div id="payQr" class="w-52 h-52 shrink-0 bg-white border border-slate-200 rounded-lg p-2 flex items-center justify-center" aria-label="QR Code do Pix"></div>
                            <div class="flex-1 w-full space-y-2">
                                <p class="text-xs text-slate-500">No celular, use “Copiar código Pix” e cole no app do banco (Pix copia e cola). O valor já vem preenchido.</p>
                                <button type="button" id="payCopyCode" data-copy="" data-copy-done="Código copiado!"
                                    class="w-full inline-flex items-center justify-center gap-2 bg-teal-700 hover:bg-teal-800 text-white text-sm font-semibold px-4 py-2.5 rounded-lg transition">
                                    <span data-copy-label>Copiar código Pix (copia e cola)</span>
                                </button>
                                <button type="button" id="payCopyKey" data-copy="" data-copy-done="Chave copiada!"
                                    class="w-full inline-flex items-center justify-center gap-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 text-sm font-semibold px-4 py-2.5 rounded-lg transition">
                                    <span data-copy-label>Copiar chave Pix</span>
                                </button>
                                <p class="text-xs text-slate-500">Chave: <strong id="payKey" class="text-slate-700"></strong> · <span id="payReceiver"></span></p>
                            </div>
                        </div>
                    </div>
                    <p id="payPixLoading" class="text-sm text-slate-500">Carregando dados do Pix…</p>

                    <div>
                        <p class="text-sm font-semibold text-slate-800 mb-2">2. Envie o comprovante</p>
                        <label for="payReceipt" class="block text-sm font-medium text-slate-700 mb-1">Comprovante do pagamento *</label>
                        <input type="file" id="payReceipt" name="receipt" required accept="application/pdf,image/jpeg,image/png,image/webp"
                            class="block w-full text-sm text-slate-700 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-slate-900 file:text-white file:font-semibold hover:file:bg-slate-800">
                        <p class="text-xs text-slate-500 mt-1">PDF, JPG, PNG ou WebP, até 5 MB. Um comprovante vale para todos os itens selecionados.</p>
                    </div>

                    <div>
                        <label for="payNotes" class="block text-sm font-medium text-slate-700 mb-1">Observações</label>
                        <textarea id="payNotes" name="notes" rows="3" maxlength="1000" placeholder="Ex.: pago em duas transferências, nome do pagador diferente…"
                            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent"></textarea>
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3 px-6 pb-5">
                    <button type="button" data-pay-close class="text-center bg-gray-200 hover:bg-gray-300 text-gray-800 font-semibold py-2.5 px-6 rounded-lg transition">Deixar para depois</button>
                    <button type="submit" id="paySubmit" class="bg-red-700 hover:bg-red-800 disabled:opacity-50 disabled:cursor-not-allowed text-white font-semibold py-2.5 px-6 rounded-lg transition">Enviar comprovante</button>
                </div>
            </form>
        </div>
    </div>

    <script src="/assets/js/lib/qrcode-generator-1.4.4.js"></script>
    <script>
    (() => {
        const csrf = <?= json_encode(Csrf::token()) ?>;
        const dojoId = <?= (int) $dojoId ?>;
        const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
        const $ = id => document.getElementById(id);
        const boxes = () => [...document.querySelectorAll('[data-charge]')];
        const selected = () => boxes().filter(b => b.checked);
        const money = cents => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        const plural = n => n === 1 ? '1 item' : `${n} itens`;

        function refresh() {
            const sel = selected();
            const cents = sel.reduce((sum, b) => sum + Math.round(parseFloat(b.dataset.amount) * 100), 0);
            $('payBar').classList.toggle('hidden', sel.length === 0);
            $('payCount').textContent = plural(sel.length);
            $('payTotal').textContent = money(cents);
            const all = $('selectAll');
            if (all) {
                all.checked = sel.length > 0 && sel.length === boxes().length;
                all.indeterminate = sel.length > 0 && sel.length < boxes().length;
            }
        }

        document.addEventListener('change', e => {
            if (e.target.matches('[data-charge]')) refresh();
            if (e.target.id === 'selectAll') {
                boxes().forEach(b => { b.checked = e.target.checked; });
                refresh();
            }
        });

        const modal = $('payModal');
        const showError = msg => { $('payError').textContent = msg || ''; $('payError').classList.toggle('hidden', !msg); };

        async function openModal() {
            const ids = selected().map(b => b.value);
            if (!ids.length) return;

            showError('');
            $('payForm').reset();
            $('payModalCount').textContent = plural(ids.length);
            $('payModalTotal').textContent = $('payTotal').textContent;
            $('payPix').classList.add('hidden');
            $('payPixLoading').classList.remove('hidden');
            $('payPixLoading').textContent = 'Carregando dados do Pix…';
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');

            const qs = new URLSearchParams();
            if (isAdmin) qs.append('dojo', dojoId);
            ids.forEach(id => qs.append('ids[]', id));

            try {
                const res = await fetch(`/fgkirs-admin/finance/pix?${qs}`, { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (!data.ok) throw new Error(data.message);

                $('payModalTotal').textContent = data.amount_label;
                $('payCopyCode').dataset.copy = data.payload;
                $('payCopyKey').dataset.copy = data.key;
                $('payKey').textContent = data.key_display;
                $('payReceiver').textContent = data.receiver;

                const qr = qrcode(0, 'M');
                qr.addData(data.payload);
                qr.make();
                $('payQr').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 8, scalable: true });
                $('payQr').querySelector('svg').setAttribute('class', 'w-full h-full');

                $('payPix').classList.remove('hidden');
                $('payPixLoading').classList.add('hidden');
            } catch (err) {
                $('payPixLoading').textContent = err.message || 'Não foi possível carregar o Pix. Você ainda pode enviar o comprovante.';
            }
        }

        function closeModal() {
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        $('payOpen').addEventListener('click', openModal);
        modal.querySelectorAll('[data-pay-close]').forEach(b => b.addEventListener('click', closeModal));
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });

        $('payForm').addEventListener('submit', async e => {
            e.preventDefault();
            showError('');

            const file = $('payReceipt').files[0];
            if (!file) return showError('Anexe o comprovante do pagamento.');
            if (file.size > 5 * 1024 * 1024) return showError('O comprovante deve ter no máximo 5 MB.');

            const body = new FormData();
            body.append('csrf_token', csrf);
            if (isAdmin) body.append('dojo_id', dojoId);
            selected().forEach(b => body.append('charge_ids[]', b.value));
            body.append('receipt', file);
            body.append('notes', $('payNotes').value);

            const btn = $('paySubmit');
            btn.disabled = true;
            btn.textContent = 'Enviando…';

            try {
                const res = await fetch('/fgkirs-admin/finance/payments', { method: 'POST', body, headers: { Accept: 'application/json' } });
                const data = await res.json().catch(() => ({ ok: false, message: 'O servidor recusou o envio. Verifique o tamanho do arquivo.' }));
                if (!data.ok) throw new Error(data.message);
                window.location.href = data.url;
            } catch (err) {
                showError(err.message || 'Não foi possível enviar o pagamento.');
                btn.disabled = false;
                btn.textContent = 'Enviar comprovante';
            }
        });

        refresh();
    })();
    </script>

<?php endif; ?>

<?php require __DIR__ . '/partials/scripts.php'; ?>
<?php require_once __DIR__ . '/../layout/footer.php'; ?>
