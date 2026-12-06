<?php
/**
 * Pix key card with a copy button. @var array|null $pix from FinanceService::pix()
 */
$keyTypeLabel = ['cnpj' => 'CNPJ', 'cpf' => 'CPF', 'email' => 'E-mail', 'phone' => 'Celular', 'random' => 'Chave aleatória'];
?>
<?php if ($pix): ?>
    <div class="bg-white rounded-xl shadow-sm p-5 mb-6 flex flex-col md:flex-row md:items-center gap-4">
        <div class="w-11 h-11 rounded-full bg-teal-50 text-teal-700 flex items-center justify-center shrink-0" aria-hidden="true">
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l9 9-9 9-9-9 9-9zm0 5l4 4-4 4-4-4 4-4z"/></svg>
        </div>
        <div class="flex-1 min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pague por Pix · <?= htmlspecialchars($keyTypeLabel[$pix['key_type']] ?? 'Chave') ?></p>
            <p class="text-lg font-bold text-slate-900 break-all"><?= htmlspecialchars($pix['key_display']) ?></p>
            <p class="text-xs text-slate-500"><?= htmlspecialchars($pix['receiver']) ?> · <?= htmlspecialchars($pix['city']) ?></p>
            <?php if ($pix['instructions'] !== ''): ?>
                <p class="text-sm text-slate-600 mt-1"><?= nl2br(htmlspecialchars($pix['instructions'])) ?></p>
            <?php endif; ?>
        </div>
        <button type="button" data-copy="<?= htmlspecialchars($pix['key']) ?>" data-copy-done="Chave copiada!"
            class="inline-flex items-center justify-center gap-2 bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold px-4 py-2.5 rounded-lg transition shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
            <span data-copy-label>Copiar chave Pix</span>
        </button>
    </div>
<?php endif; ?>
