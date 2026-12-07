<?php
/**
 * President's view of every dojo: who owes what (by kind of debt), payments to confirm and
 * what was received in the year.
 *
 * @var int $year @var array $balances @var array $awaiting @var array $recentPayments
 * @var array $paidByCategory @var array $totals @var array|null $pix
 */
use Domain\Finance\ChargeCategory;
use Domain\Finance\PaymentStatus;
use Helpers\Format;

require_once __DIR__ . '/../layout/header.php';

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$eye = '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>';

usort($balances, fn ($a, $b) => ($b['pending'] + $b['in_review']) <=> ($a['pending'] + $a['in_review']) ?: strcmp($a['dojo_name'], $b['dojo_name']));

$yearTotals = ['n' => 0, 'fgkirs' => 0.0, 'cbki' => 0.0, 'total' => 0.0];
foreach ($paidByCategory as $row) {
    $yearTotals['n'] += (int) $row['n'];
    $yearTotals['fgkirs'] += (float) $row['fgkirs'];
    $yearTotals['cbki'] += (float) $row['cbki'];
    $yearTotals['total'] += (float) $row['total'];
}
?>

<div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-3">
    <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Financeiro</h1>
        <p class="text-sm text-slate-500 mt-1">O que cada dojo deve à Federação, pagamentos a conferir e a contabilidade do ano.</p>
    </div>
    <div class="flex items-center gap-2">
    <a href="/fgkirs-admin/finance/cbki?year=<?= $year ?>" class="bg-white shadow-sm text-slate-700 hover:text-red-700 text-sm font-semibold px-4 py-2.5 rounded-lg transition">Repasse CBKI</a>
    <a href="/fgkirs-admin/finance/annual" class="bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold px-4 py-2.5 rounded-lg transition">Lançar anuidades</a>
    <a href="/fgkirs-admin/finance/settings" title="Configurações do Financeiro (Pix e valores)" aria-label="Configurações do Financeiro"
        class="w-10 h-10 inline-flex items-center justify-center rounded-lg bg-white shadow-sm text-slate-600 hover:text-red-700">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
    </a>
    </div>
</div>

<?php if (!$pix): ?>
    <div class="mb-6 rounded-lg bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 text-sm">
        A chave Pix ainda não está configurada: os dojos não verão o QR Code. <a href="/fgkirs-admin/finance/settings" class="font-semibold underline">Configurar agora</a>.
    </div>
<?php endif; ?>

<?php require __DIR__ . '/partials/summary_cards.php'; ?>

<!-- Payments awaiting confirmation -->
<section class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
    <h2 class="px-5 py-3 border-b border-slate-200 font-semibold text-slate-900">
        Pagamentos aguardando confirmação
        <?php if ($awaiting): ?><span class="ml-1 text-xs font-bold bg-blue-600 text-white rounded-full px-2 py-0.5"><?= count($awaiting) ?></span><?php endif; ?>
    </h2>
    <?php if ($awaiting === []): ?>
        <p class="px-5 py-6 text-sm text-slate-500">Nenhum pagamento para conferir.</p>
    <?php else: ?>
        <ul class="divide-y divide-slate-100">
            <?php foreach ($awaiting as $p): ?>
                <li class="flex items-center gap-4 px-5 py-3">
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold text-slate-900"><?= $e($p['dojo_name']) ?></p>
                        <p class="text-xs text-slate-500">#<?= (int) $p['id'] ?> · <?= Format::plural((int) $p['charges_count'], 'item', 'itens') ?> · enviado em <?= date('d/m/Y H:i', strtotime($p['submitted_at'])) ?></p>
                    </div>
                    <p class="font-bold text-slate-900 shrink-0"><?= Format::money((float) $p['amount']) ?></p>
                    <a href="/fgkirs-admin/finance/payments/<?= (int) $p['id'] ?>" title="Conferir pagamento" aria-label="Conferir pagamento #<?= (int) $p['id'] ?>"
                        class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-blue-600 hover:bg-blue-50 shrink-0"><?= $eye ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<!-- Dojos -->
<section class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
    <h2 class="px-5 py-3 border-b border-slate-200 font-semibold text-slate-900">Situação por dojo</h2>
    <?php if ($balances === []): ?>
        <p class="px-5 py-6 text-sm text-slate-500">Nenhuma cobrança lançada ainda. Elas aparecem quando os dojos geram certificados.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-900 text-white">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wider">Dojo</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wider">Em aberto por tipo</th>
                        <th class="px-5 py-3 text-right text-xs font-medium uppercase tracking-wider">Em aberto</th>
                        <th class="px-5 py-3 text-right text-xs font-medium uppercase tracking-wider">Em análise</th>
                        <th class="px-5 py-3 text-right text-xs font-medium uppercase tracking-wider">Pago</th>
                        <th class="px-3 py-3"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($balances as $b): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-semibold text-slate-900"><?= $e($b['dojo_name']) ?></td>
                            <td class="px-5 py-3">
                                <div class="flex flex-wrap gap-1">
                                    <?php foreach ($b['open_by_category'] as $cat => $amount): ?>
                                        <span class="text-xs bg-slate-100 text-slate-700 rounded px-2 py-0.5"><?= $e(ChargeCategory::label($cat)) ?>: <strong><?= Format::money($amount) ?></strong></span>
                                    <?php endforeach; ?>
                                    <?php if ($b['open_by_category'] === []): ?><span class="text-xs text-green-700 font-semibold">Em dia</span><?php endif; ?>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-right font-bold <?= $b['pending'] > 0 ? 'text-amber-700' : 'text-slate-400' ?>"><?= Format::money($b['pending']) ?></td>
                            <td class="px-5 py-3 text-right <?= $b['in_review'] > 0 ? 'text-blue-700 font-semibold' : 'text-slate-400' ?>"><?= Format::money($b['in_review']) ?></td>
                            <td class="px-5 py-3 text-right text-green-700"><?= Format::money($b['paid']) ?></td>
                            <td class="px-3 py-3 text-right">
                                <a href="/fgkirs-admin/finance?dojo=<?= (int) $b['dojo_id'] ?>" title="Ver financeiro do dojo" aria-label="Ver financeiro de <?= $e($b['dojo_name']) ?>"
                                    class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-blue-600 hover:bg-blue-50"><?= $eye ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Accounting -->
<section class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
    <div class="px-5 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
        <h2 class="font-semibold text-slate-900">Recebido em <?= $year ?> (pagamentos confirmados)</h2>
        <form method="GET" action="/fgkirs-admin/finance" class="flex items-center gap-2">
            <label for="year" class="text-sm text-slate-600">Ano</label>
            <select id="year" name="year" onchange="this.form.submit()" class="px-3 py-1.5 border border-slate-300 rounded-lg text-sm">
                <?php for ($y = (int) date('Y') + 1; $y >= 2026; $y--): ?>
                    <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </form>
    </div>
    <?php if ($paidByCategory === []): ?>
        <p class="px-5 py-6 text-sm text-slate-500">Nenhum pagamento confirmado em <?= $year ?>.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-2.5 text-left text-xs font-semibold uppercase tracking-wider">Tipo</th>
                        <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider">Itens</th>
                        <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider">FGKIRS</th>
                        <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider">CBKI</th>
                        <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($paidByCategory as $row): ?>
                        <tr>
                            <td class="px-5 py-2.5 font-medium text-slate-900"><?= $e(ChargeCategory::label($row['category'])) ?></td>
                            <td class="px-5 py-2.5 text-right"><?= (int) $row['n'] ?></td>
                            <td class="px-5 py-2.5 text-right"><?= Format::money((float) $row['fgkirs']) ?></td>
                            <td class="px-5 py-2.5 text-right"><?= Format::money((float) $row['cbki']) ?></td>
                            <td class="px-5 py-2.5 text-right font-bold"><?= Format::money((float) $row['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="bg-slate-50 font-bold">
                    <tr>
                        <td class="px-5 py-2.5">Total</td>
                        <td class="px-5 py-2.5 text-right"><?= $yearTotals['n'] ?></td>
                        <td class="px-5 py-2.5 text-right"><?= Format::money($yearTotals['fgkirs']) ?></td>
                        <td class="px-5 py-2.5 text-right"><?= Format::money($yearTotals['cbki']) ?></td>
                        <td class="px-5 py-2.5 text-right text-green-700"><?= Format::money($yearTotals['total']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Recently reviewed -->
<?php if ($recentPayments): ?>
    <section class="bg-white rounded-xl shadow-sm overflow-hidden">
        <h2 class="px-5 py-3 border-b border-slate-200 font-semibold text-slate-900">Últimos pagamentos conferidos</h2>
        <ul class="divide-y divide-slate-100">
            <?php foreach ($recentPayments as $p): ?>
                <li class="flex items-center gap-4 px-5 py-3">
                    <div class="flex-1 min-w-0">
                        <p class="font-medium text-slate-900"><?= $e($p['dojo_name']) ?></p>
                        <p class="text-xs text-slate-500">#<?= (int) $p['id'] ?> · <?= Format::plural((int) $p['charges_count'], 'item', 'itens') ?> · <?= date('d/m/Y', strtotime($p['reviewed_at'] ?? $p['submitted_at'])) ?></p>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="font-bold text-slate-900"><?= Format::money((float) $p['amount']) ?></p>
                        <span class="inline-block text-xs font-semibold px-2 py-0.5 rounded-full <?= PaymentStatus::badge($p['status']) ?>"><?= $e(PaymentStatus::label($p['status'])) ?></span>
                    </div>
                    <a href="/fgkirs-admin/finance/payments/<?= (int) $p['id'] ?>" title="Ver pagamento" aria-label="Ver pagamento #<?= (int) $p['id'] ?>"
                        class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-blue-600 hover:bg-blue-50 shrink-0"><?= $eye ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
