<?php
/**
 * President: CBKI share of the payments received in a year, per dojo. Basis for the repass
 * (the Pix lands in the federation account; passing the money on happens outside the system).
 *
 * @var int $year @var array $rows
 */
use Domain\Finance\ChargeCategory;
use Helpers\Format;

require_once __DIR__ . '/../layout/header.php';

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);

$totals = ['n' => 0, 'fgkirs' => 0.0, 'cbki' => 0.0, 'total' => 0.0];
$byDojo = [];
foreach ($rows as $r) {
    $totals['n'] += (int) $r['n'];
    $totals['fgkirs'] += (float) $r['fgkirs'];
    $totals['cbki'] += (float) $r['cbki'];
    $totals['total'] += (float) $r['total'];
    $byDojo[$r['dojo_name']][] = $r;
}
?>

<div class="mb-6">
    <a href="/fgkirs-admin/finance?year=<?= $year ?>" class="text-sm text-red-700 hover:underline">← Financeiro</a>
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Repasse CBKI · <?= $year ?></h1>
            <p class="text-sm text-slate-500 mt-1">Parte da CBKI nos pagamentos confirmados no ano. O dinheiro entra na conta da FGKIRS; o repasse é feito fora do sistema.</p>
        </div>
        <div class="flex items-center gap-2">
            <form method="GET" action="/fgkirs-admin/finance/cbki" class="flex items-center gap-2">
                <label for="year" class="text-sm text-slate-600">Ano</label>
                <select id="year" name="year" onchange="this.form.submit()" class="px-3 py-1.5 border border-slate-300 rounded-lg text-sm">
                    <?php for ($y = (int) date('Y') + 1; $y >= 2026; $y--): ?>
                        <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </form>
            <?php if ($rows): ?>
                <a href="/fgkirs-admin/finance/cbki?year=<?= $year ?>&csv=1" title="Baixar planilha (CSV)" aria-label="Baixar planilha CSV"
                    class="w-10 h-10 inline-flex items-center justify-center rounded-lg bg-white shadow-sm text-slate-600 hover:text-red-700">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="bg-white rounded-xl shadow-sm border-l-4 border-red-700 p-5 mb-6">
    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">A repassar à CBKI em <?= $year ?></p>
    <p class="text-3xl font-bold text-slate-900"><?= Format::money($totals['cbki']) ?></p>
    <p class="text-xs text-slate-500 mt-1">de <?= Format::money($totals['total']) ?> recebidos em itens com parte CBKI · FGKIRS fica com <?= Format::money($totals['fgkirs']) ?></p>
</div>

<section class="bg-white rounded-xl shadow-sm overflow-hidden">
    <?php if ($rows === []): ?>
        <p class="px-5 py-6 text-sm text-slate-500">Nenhum pagamento com parte CBKI confirmado em <?= $year ?>.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-2.5 text-left text-xs font-semibold uppercase tracking-wider">Dojo / tipo</th>
                        <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider">Itens</th>
                        <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider">FGKIRS</th>
                        <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider">CBKI</th>
                        <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($byDojo as $dojo => $items): ?>
                        <?php foreach ($items as $i => $r): ?>
                            <tr>
                                <td class="px-5 py-2.5 <?= $i === 0 ? 'font-medium text-slate-900' : 'text-slate-500' ?>">
                                    <?= $i === 0 ? $e($dojo) . ' · ' : '&nbsp;&nbsp;↳ ' ?><?= $e(ChargeCategory::label($r['category'])) ?>
                                </td>
                                <td class="px-5 py-2.5 text-right"><?= (int) $r['n'] ?></td>
                                <td class="px-5 py-2.5 text-right"><?= Format::money((float) $r['fgkirs']) ?></td>
                                <td class="px-5 py-2.5 text-right font-semibold"><?= Format::money((float) $r['cbki']) ?></td>
                                <td class="px-5 py-2.5 text-right"><?= Format::money((float) $r['total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="bg-slate-50 font-bold">
                    <tr>
                        <td class="px-5 py-2.5">Total</td>
                        <td class="px-5 py-2.5 text-right"><?= $totals['n'] ?></td>
                        <td class="px-5 py-2.5 text-right"><?= Format::money($totals['fgkirs']) ?></td>
                        <td class="px-5 py-2.5 text-right text-red-700"><?= Format::money($totals['cbki']) ?></td>
                        <td class="px-5 py-2.5 text-right"><?= Format::money($totals['total']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
