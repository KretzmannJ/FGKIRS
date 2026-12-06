<?php
/**
 * President: preview + launch of the annual fee (affiliation) of a year.
 *
 * @var array $preview from FinanceService::previewAnnualFees()
 */
use Helpers\Csrf;
use Helpers\Format;

require_once __DIR__ . '/../layout/header.php';

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$year = $preview['year'];
$quotes = $preview['quotes'];
$black = $quotes['annual_black_belt'];
$brown = $quotes['annual_brown_belt'];
$canLaunch = $preview['new_count'] > 0;
?>

<div class="mb-6">
    <a href="/fgkirs-admin/finance" class="text-sm text-red-700 hover:underline">← Financeiro</a>
    <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Lançar anuidades <?= $year ?></h1>
    <p class="text-sm text-slate-500 mt-1">Cobrança anual de afiliação dos atletas faixa preta e faixa marrom ativos, lançada no Financeiro de cada dojo (aba “Anuidades”). Convidados não entram.</p>
</div>

<form method="GET" action="/fgkirs-admin/finance/annual" class="flex items-center gap-2 mb-4">
    <label for="year" class="text-sm text-slate-600">Ano</label>
    <select id="year" name="year" onchange="this.form.submit()" class="px-3 py-1.5 border border-slate-300 rounded-lg text-sm">
        <?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 1; $y--): ?>
            <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
    </select>
</form>

<div class="grid sm:grid-cols-2 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-sm border-l-4 border-slate-900 px-5 py-4">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Faixa preta</p>
        <p class="text-2xl font-bold text-slate-900"><?= $black ? Format::money($black['total']) : '—' ?></p>
        <p class="text-xs text-slate-500"><?= $black ? $e($black['item_label']) . ' · FGKIRS ' . Format::money($black['fgkirs']) . ' + CBKI ' . Format::money($black['cbki']) : 'Sem item ligado: não será lançada' ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border-l-4 border-amber-800 px-5 py-4">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Faixa marrom</p>
        <p class="text-2xl font-bold text-slate-900"><?= $brown ? Format::money($brown['total']) : '—' ?></p>
        <p class="text-xs text-slate-500"><?= $brown ? $e($brown['item_label']) . ' · FGKIRS ' . Format::money($brown['fgkirs']) : 'Sem item ligado: não será lançada' ?></p>
    </div>
</div>
<?php if (!$black || !$brown): ?>
    <p class="mb-4 text-sm text-yellow-800 bg-yellow-50 border border-yellow-200 rounded-lg px-4 py-3">
        Há anuidade sem item da Tabela de Custas. <a href="/fgkirs-admin/finance/settings" class="font-semibold underline">Ligar em Configurações</a>.
    </p>
<?php endif; ?>

<?php if ($preview['dojos'] === []): ?>
    <div class="bg-white rounded-xl shadow-sm p-10 text-center text-slate-500">Nenhum atleta faixa preta ou marrom ativo encontrado.</div>
<?php else: ?>
    <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-900 text-white">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wider">Dojo</th>
                        <th class="px-5 py-3 text-right text-xs font-medium uppercase tracking-wider">Faixa preta</th>
                        <th class="px-5 py-3 text-right text-xs font-medium uppercase tracking-wider">Faixa marrom</th>
                        <th class="px-5 py-3 text-right text-xs font-medium uppercase tracking-wider">Já lançados</th>
                        <th class="px-5 py-3 text-right text-xs font-medium uppercase tracking-wider">A lançar</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($preview['dojos'] as $d): ?>
                        <tr class="align-top">
                            <td class="px-5 py-3 font-semibold text-slate-900">
                                <?= $e($d['dojo_name']) ?>
                                <?php if ($d['athletes']): ?>
                                    <details class="mt-1 font-normal">
                                        <summary class="text-xs text-blue-700 cursor-pointer">ver atletas</summary>
                                        <ul class="text-xs text-slate-600 mt-1 space-y-0.5">
                                            <?php foreach ($d['athletes'] as $a): ?>
                                                <li><?= $e($a['name']) ?> · <?= $a['class'] === 'black' ? 'preta' : 'marrom' ?> · <?= Format::money($a['amount']) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 text-right"><?= (int) $d['black'] ?></td>
                            <td class="px-5 py-3 text-right"><?= (int) $d['brown'] ?></td>
                            <td class="px-5 py-3 text-right text-slate-500"><?= (int) $d['already'] ?></td>
                            <td class="px-5 py-3 text-right font-bold"><?= Format::money($d['new_total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="bg-slate-50 font-bold">
                    <tr>
                        <td class="px-5 py-3" colspan="3"><?= Format::plural($preview['new_count'], 'anuidade nova', 'anuidades novas') ?></td>
                        <td class="px-5 py-3 text-right text-slate-500"><?= (int) $preview['already_count'] ?></td>
                        <td class="px-5 py-3 text-right text-green-700"><?= Format::money($preview['new_total']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if ($preview['skipped_no_price'] > 0): ?>
    <p class="mb-4 text-sm text-slate-600"><?= Format::plural($preview['skipped_no_price'], 'atleta fica', 'atletas ficam') ?> de fora por falta de item ligado.</p>
<?php endif; ?>

<form method="POST" action="/fgkirs-admin/finance/annual"
    onsubmit="return confirm('Lançar <?= $e(Format::plural($preview['new_count'], 'anuidade', 'anuidades')) ?> de <?= $year ?> (<?= $e(Format::money($preview['new_total'])) ?>) nos Financeiros dos dojos? Os dojos passam a ver esses valores como devidos. Quem já tem anuidade de <?= $year ?> lançada não é cobrado de novo; cancelar uma cobrança errada é possível depois, uma a uma.');">
    <?= Csrf::field() ?>
    <input type="hidden" name="year" value="<?= $year ?>">
    <button type="submit" <?= $canLaunch ? '' : 'disabled' ?>
        class="bg-red-700 hover:bg-red-800 text-white font-semibold py-2.5 px-6 rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed">
        Lançar <?= $canLaunch ? Format::plural($preview['new_count'], 'anuidade', 'anuidades') : 'anuidades' ?>
    </button>
</form>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
