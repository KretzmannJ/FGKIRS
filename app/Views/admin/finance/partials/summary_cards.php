<?php
/**
 * @var array $totals status => [count, total]
 */
use Helpers\Format;

$card = static function (string $label, array $data, string $accent, string $hint) {
    ?>
    <div class="bg-white rounded-xl shadow-sm border-l-4 <?= $accent ?> px-5 py-4">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500"><?= htmlspecialchars($label) ?></p>
        <p class="text-2xl font-bold text-slate-900 mt-1"><?= Format::money((float) ($data['total'] ?? 0)) ?></p>
        <p class="text-xs text-slate-500 mt-0.5"><?= Format::plural((int) ($data['count'] ?? 0), 'item', 'itens') ?> · <?= htmlspecialchars($hint) ?></p>
    </div>
    <?php
};
?>
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <?php $card('Em aberto', $totals['pending'] ?? [], 'border-amber-400', 'aguardando pagamento'); ?>
    <?php $card('Em análise', $totals['in_review'] ?? [], 'border-blue-500', 'comprovante enviado'); ?>
    <?php $card('Pago', $totals['paid'] ?? [], 'border-green-600', 'confirmado pela Federação'); ?>
</div>
