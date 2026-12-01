<?php
use Helpers\Format;
use Models\FeeSchedule;

require_once __DIR__ . '/partials/public_header.php';

$settings = $schedule['settings'] ?? [];
$sections = $schedule['sections'] ?? [];
$period   = $settings['reference_period'] ?? '';
$updated  = !empty($settings['updated_at']) ? date('d/m/Y', strtotime($settings['updated_at'])) : null;
?>

<div class="bg-slate-900 border-b border-slate-700/50">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 py-8">
        <p class="text-xs font-semibold uppercase tracking-widest text-rs-red mb-1">A FGKIRS</p>
        <h1 class="text-2xl sm:text-3xl font-bold text-white">
            Tabela de Custas<?= $period ? ' ' . htmlspecialchars($period) : '' ?>
        </h1>
        <p class="text-slate-400 text-sm mt-1">Valores de filiação, registros, competições, certificados e anuidades</p>
    </div>
    <div class="rs-bar h-1 w-full"></div>
</div>

<section class="bg-slate-50 py-10 sm:py-14">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 space-y-8">

        <?php if (empty($sections)): ?>
            <div class="bg-white rounded-2xl shadow border border-slate-100 p-10 text-center text-slate-500">
                A tabela de custas está em atualização. Em caso de dúvida, fale com a Federação.
            </div>
        <?php endif; ?>

        <?php if (!empty($settings['highlight_title']) && $settings['highlight_amount'] !== null): ?>
            <div class="relative overflow-hidden bg-white rounded-2xl shadow-lg border border-slate-100">
                <div class="absolute inset-y-0 left-0 w-1.5 bg-rs-red"></div>
                <div class="p-6 sm:p-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pl-8">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-widest text-rs-red mb-1">Novos filiados</p>
                        <h2 class="text-xl sm:text-2xl font-bold text-slate-900">
                            <?= htmlspecialchars($settings['highlight_title']) ?>
                        </h2>
                        <?php if (!empty($settings['highlight_note'])): ?>
                            <p class="text-sm text-slate-500 mt-1 max-w-xl"><?= htmlspecialchars($settings['highlight_note']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="shrink-0 sm:text-right">
                        <p class="font-heading text-4xl sm:text-5xl font-bold text-slate-900 tracking-wide">
                            <?= htmlspecialchars(Format::money((float) $settings['highlight_amount'])) ?>
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php foreach ($sections as $section):
            $showTotal = !empty($section['show_total']);
            $notes     = FeeSchedule::paragraphs($section['notes'] ?? '');
            ?>
            <div class="bg-white rounded-2xl shadow border border-slate-100 overflow-hidden">
                <div class="px-5 sm:px-6 py-4 bg-slate-900 flex items-center gap-3">
                    <span class="h-5 w-1 rounded-full bg-rs-yellow"></span>
                    <h2 class="text-base sm:text-lg font-bold text-white uppercase tracking-wide">
                        <?= htmlspecialchars($section['title']) ?>
                    </h2>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs uppercase tracking-widest text-slate-500 bg-slate-50 border-b border-slate-100">
                                <th scope="col" class="text-left font-semibold px-5 sm:px-6 py-3">Descrição</th>
                                <th scope="col" class="text-right font-semibold px-3 py-3 whitespace-nowrap">FGKIRS</th>
                                <th scope="col" class="text-right font-semibold px-3 py-3 whitespace-nowrap">CBKI</th>
                                <?php if ($showTotal): ?>
                                    <th scope="col" class="text-right font-semibold px-5 sm:px-6 py-3 whitespace-nowrap">Total</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($section['items'] as $item): ?>
                                <tr class="hover:bg-slate-50 transition">
                                    <th scope="row" class="text-left font-medium text-slate-800 px-5 sm:px-6 py-3.5">
                                        <?= htmlspecialchars($item['label']) ?>
                                    </th>
                                    <td class="text-right px-3 py-3.5 whitespace-nowrap tabular-nums text-slate-700">
                                        <?= htmlspecialchars(Format::money($item['fgkirs_amount'] !== null ? (float) $item['fgkirs_amount'] : null)) ?>
                                    </td>
                                    <td class="text-right px-3 py-3.5 whitespace-nowrap tabular-nums text-slate-700">
                                        <?= htmlspecialchars(Format::money($item['cbki_amount'] !== null ? (float) $item['cbki_amount'] : null)) ?>
                                    </td>
                                    <?php if ($showTotal): ?>
                                        <td class="text-right px-5 sm:px-6 py-3.5 whitespace-nowrap tabular-nums font-bold text-slate-900">
                                            <?= htmlspecialchars(Format::money(FeeSchedule::total($item))) ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($section['items'])): ?>
                                <tr><td colspan="4" class="px-6 py-6 text-center text-slate-400">Nenhum item cadastrado.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($notes): ?>
                    <div class="px-5 sm:px-6 py-4 bg-slate-50 border-t border-slate-100 space-y-1.5">
                        <?php foreach ($notes as $note): ?>
                            <p class="text-xs text-slate-500 leading-relaxed"><?= htmlspecialchars($note) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php $general = FeeSchedule::paragraphs($settings['general_notes'] ?? ''); ?>
        <?php if ($general): ?>
            <div class="bg-white rounded-2xl shadow border border-slate-100 border-l-4 border-l-rs-yellow p-5 sm:p-6">
                <h2 class="text-sm font-bold uppercase tracking-widest text-slate-700 mb-3">Condições e prazos</h2>
                <ul class="space-y-2 text-sm text-slate-600 leading-relaxed list-disc pl-5">
                    <?php foreach ($general as $note): ?>
                        <li><?= htmlspecialchars($note) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php
        $fp = $profile ?? [];
        $wa = preg_replace('/\D/', '', $fp['whatsapp'] ?? '');
        if ($wa && !str_starts_with($wa, '55')) {
            $wa = '55' . $wa;
        }
        ?>
        <?php if ($wa || !empty($fp['email'])): ?>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-slate-900 rounded-2xl p-6">
                <p class="text-slate-300 text-sm">Dúvidas sobre valores, negociação ou filiação? Fale com a Federação.</p>
                <div class="flex flex-wrap gap-3">
                    <?php if ($wa): ?>
                        <a href="https://wa.me/<?= $wa ?>" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-2 bg-[#25D366] hover:bg-[#1EBE5A] text-white text-sm font-semibold px-5 py-2.5 rounded-lg transition">
                            WhatsApp <?= htmlspecialchars(Format::phone($fp['whatsapp'])) ?>
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($fp['email'])): ?>
                        <a href="mailto:<?= htmlspecialchars($fp['email']) ?>"
                           class="inline-flex items-center gap-2 border border-slate-600 hover:bg-slate-800 text-white text-sm font-semibold px-5 py-2.5 rounded-lg transition">
                            <?= htmlspecialchars($fp['email']) ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($updated): ?>
            <p class="text-xs text-slate-400 text-right">Última atualização: <?= $updated ?></p>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/partials/public_footer.php'; ?>
