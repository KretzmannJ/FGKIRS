<?php
/**
 * One payment: items it covers, receipt, notes. The president confirms or rejects here.
 *
 * @var array $payment @var array $charges
 */
use Domain\Finance\ChargeStatus;
use Domain\Finance\PaymentStatus;
use Helpers\Auth;
use Helpers\Csrf;
use Helpers\Format;
use Helpers\PaymentReceipt;

require_once __DIR__ . '/../layout/header.php';

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$isAdmin    = Auth::isAdmin();
$reviewable = PaymentStatus::isReviewable($payment['status']);
$receiptUrl = '/fgkirs-admin/finance/payments/' . (int) $payment['id'] . '/receipt';
$isImage    = $payment['receipt_file'] && str_starts_with(PaymentReceipt::contentType($payment['receipt_file']), 'image/');
$backUrl    = $isAdmin ? '/fgkirs-admin/finance?dojo=' . (int) $payment['dojo_id'] . '&tab=payments' : '/fgkirs-admin/finance?tab=payments';
?>

<div class="mb-6">
    <a href="<?= $e($backUrl) ?>" class="text-sm text-red-700 hover:underline">← Pagamentos de <?= $e($payment['dojo_name']) ?></a>
    <div class="flex flex-wrap items-center gap-3 mt-1">
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Pagamento #<?= (int) $payment['id'] ?></h1>
        <span class="text-sm font-semibold px-3 py-1 rounded-full <?= PaymentStatus::badge($payment['status']) ?>"><?= $e(PaymentStatus::label($payment['status'])) ?></span>
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-xl shadow-sm p-5 grid sm:grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Valor</p>
                <p class="text-2xl font-bold text-slate-900"><?= Format::money((float) $payment['amount']) ?></p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Dojo</p>
                <p class="font-semibold text-slate-900"><?= $e($payment['dojo_name']) ?></p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Enviado</p>
                <p class="text-slate-800"><?= date('d/m/Y H:i', strtotime($payment['submitted_at'])) ?><?= $payment['submitted_by_name'] ? ' · ' . $e($payment['submitted_by_name']) : '' ?></p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Forma</p>
                <p class="text-slate-800"><?= $payment['method'] === 'pix_manual' ? 'Pix com comprovante' : ($payment['method'] === 'manual' ? 'Baixa manual do Presidente' : $e($payment['method'])) ?></p>
            </div>
            <?php if ($payment['notes']): ?>
                <div class="sm:col-span-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Observações do dojo</p>
                    <p class="text-slate-800 whitespace-pre-line"><?= $e($payment['notes']) ?></p>
                </div>
            <?php endif; ?>
            <?php if ($payment['reviewed_at']): ?>
                <div class="sm:col-span-2 rounded-lg px-4 py-3 <?= $payment['status'] === PaymentStatus::REJECTED ? 'bg-red-50 text-red-900' : 'bg-green-50 text-green-900' ?>">
                    <p class="font-semibold">
                        <?= $e(PaymentStatus::label($payment['status'])) ?> em <?= date('d/m/Y H:i', strtotime($payment['reviewed_at'])) ?>
                        <?= $payment['reviewed_by_name'] ? ' por ' . $e($payment['reviewed_by_name']) : '' ?>
                    </p>
                    <?php if ($payment['review_notes']): ?>
                        <p class="mt-1 whitespace-pre-line"><?= $e($payment['review_notes']) ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            <h2 class="px-5 py-3 border-b border-slate-200 font-semibold text-slate-900"><?= Format::plural(count($charges), 'item pago', 'itens pagos') ?> neste comprovante</h2>
            <ul class="divide-y divide-slate-100">
                <?php foreach ($charges as $c): ?>
                    <li class="flex items-center gap-3 px-5 py-3">
                        <div class="flex-1 min-w-0">
                            <p class="font-medium text-slate-900 break-words"><?= $e($c['description']) ?></p>
                            <p class="text-xs text-slate-500"><?= date('d/m/Y', strtotime($c['created_at'])) ?></p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="font-bold text-slate-900"><?= Format::money((float) $c['paid_amount']) ?></p>
                            <span class="inline-block text-xs font-semibold px-2 py-0.5 rounded-full <?= ChargeStatus::badge($c['status']) ?>"><?= $e(ChargeStatus::label($c['status'])) ?></span>
                        </div>
                        <?php if ($isAdmin && $reviewable && $c['status'] === ChargeStatus::IN_REVIEW): ?>
                            <?php $itemUrl = '/fgkirs-admin/finance/payments/' . (int) $payment['id'] . '/charges/' . (int) $c['id']; ?>
                            <form method="POST" action="<?= $itemUrl ?>/confirm" class="shrink-0"
                                onsubmit="return confirm('Confirmar o recebimento de <?= $e(Format::money((float) $c['paid_amount'])) ?> referente a &quot;<?= $e(addslashes($c['description'])) ?>&quot;? Só este item será marcado como pago.');">
                                <?= Csrf::field() ?>
                                <button type="submit" title="Confirmar este item" aria-label="Confirmar este item"
                                    class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-green-600 hover:bg-green-50">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </form>
                            <form method="POST" action="<?= $itemUrl ?>/reject" class="shrink-0" data-reject-item="<?= $e($c['description']) ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="review_notes" value="">
                                <button type="submit" title="Recusar este item" aria-label="Recusar este item"
                                    class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-red-600 hover:bg-red-50">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </form>
                        <?php endif; ?>
                        <?php if ($c['certificate_id']): ?>
                            <a href="/fgkirs-admin/certificates/<?= (int) $c['certificate_id'] ?>" target="_blank" rel="noopener"
                                title="Abrir certificado" aria-label="Abrir certificado"
                                class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-blue-600 hover:bg-blue-50 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <div class="space-y-6">
        <div class="bg-white rounded-xl shadow-sm p-5">
            <h2 class="font-semibold text-slate-900 mb-3">Comprovante</h2>
            <?php if ($payment['receipt_file']): ?>
                <?php if ($isImage): ?>
                    <a href="<?= $e($receiptUrl) ?>" target="_blank" rel="noopener">
                        <img src="<?= $e($receiptUrl) ?>" alt="Comprovante do pagamento #<?= (int) $payment['id'] ?>" class="w-full rounded-lg border border-slate-200">
                    </a>
                <?php endif; ?>
                <a href="<?= $e($receiptUrl) ?>" target="_blank" rel="noopener"
                    class="mt-3 w-full inline-flex items-center justify-center gap-2 bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold px-4 py-2.5 rounded-lg transition">
                    Abrir comprovante
                </a>
                <p class="text-xs text-slate-500 mt-2 break-all"><?= $e($payment['receipt_original_name']) ?></p>
            <?php else: ?>
                <p class="text-sm text-slate-500">Sem comprovante anexado.</p>
            <?php endif; ?>
        </div>

        <?php if ($isAdmin && $reviewable): ?>
            <div class="bg-white rounded-xl shadow-sm p-5 space-y-4">
                <h2 class="font-semibold text-slate-900">Conferência do Presidente</h2>
                <p class="text-sm text-slate-600">Confira o valor e o comprovante no extrato antes de confirmar. Para dar baixa em um item só (ex.: uma anuidade), use os ícones ao lado de cada item; os botões abaixo valem para todos os itens ainda em análise.</p>

                <form method="POST" action="/fgkirs-admin/finance/payments/<?= (int) $payment['id'] ?>/confirm"
                    onsubmit="return confirm('Confirmar o recebimento de <?= $e(Format::money((float) $payment['amount'])) ?>? Os itens ainda em análise serão marcados como pagos.');">
                    <?= Csrf::field() ?>
                    <label for="confirmNotes" class="block text-sm font-medium text-slate-700 mb-1">Observação (opcional)</label>
                    <input type="text" id="confirmNotes" name="review_notes" maxlength="500"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm mb-2 focus:ring-2 focus:ring-green-600 focus:border-transparent">
                    <button type="submit" class="w-full bg-green-700 hover:bg-green-800 text-white font-semibold py-2.5 rounded-lg transition">Confirmar pagamento</button>
                </form>

                <form method="POST" action="/fgkirs-admin/finance/payments/<?= (int) $payment['id'] ?>/reject" class="pt-4 border-t border-slate-200"
                    onsubmit="return confirm('Recusar este pagamento? Os itens voltam a ficar em aberto para o dojo e ele verá o motivo.');">
                    <?= Csrf::field() ?>
                    <label for="rejectNotes" class="block text-sm font-medium text-slate-700 mb-1">Motivo da recusa *</label>
                    <textarea id="rejectNotes" name="review_notes" required maxlength="500" rows="2" placeholder="Ex.: valor do comprovante diferente do total"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm mb-2 focus:ring-2 focus:ring-red-700 focus:border-transparent"></textarea>
                    <button type="submit" class="w-full bg-white border border-red-300 text-red-700 hover:bg-red-50 font-semibold py-2.5 rounded-lg transition">Recusar pagamento</button>
                </form>
            </div>
        <?php elseif ($reviewable): ?>
            <div class="rounded-xl bg-blue-50 border border-blue-200 text-blue-900 p-4 text-sm">
                A Federação vai conferir o comprovante. Enquanto isso, os itens ficam “Em análise”.
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Item-level rejection: asks the reason the dojo will see.
document.addEventListener('submit', e => {
    const form = e.target.closest('[data-reject-item]');
    if (!form) return;
    const reason = prompt('Motivo da recusa de "' + form.dataset.rejectItem + '" (o dojo verá esta mensagem):');
    if (reason === null || reason.trim() === '') { e.preventDefault(); return; }
    form.querySelector('[name="review_notes"]').value = reason.trim();
});
</script>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
