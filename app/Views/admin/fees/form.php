<?php
use Helpers\Csrf;
use Models\FeeSchedule;

$settings = $schedule['settings'] ?? [];
$sections = $schedule['sections'] ?? [];

require_once __DIR__ . '/../layout/header.php';

$input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent';
$trash = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
?>

<div class="mb-6">
    <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Tabela de Custas</h1>
    <p class="text-sm text-slate-500 mt-1">
        Valores exibidos na página pública
        <a href="/tabela-de-custas" target="_blank" class="text-red-700 hover:underline">/tabela-de-custas</a>.
        Somente o Presidente pode editar. Deixe o valor em branco para exibir "—" (não cobrado).
    </p>
</div>

<?php if (!$available): ?>
    <div class="mb-6 rounded-lg bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 text-sm">
        As tabelas ainda não existem no banco. Aplique a migration <code>014_fee_schedule</code>
        (<code>database/manual/14_tabela_de_custas.sql</code> no phpMyAdmin) antes de editar.
    </div>
<?php endif; ?>

<form action="/fgkirs-admin/fees/update" method="POST" id="feeForm" class="max-w-4xl space-y-6">
    <?= Csrf::field() ?>

    <!-- Destaque e período -->
    <div class="bg-white rounded-lg shadow p-6 space-y-4">
        <h2 class="font-semibold text-slate-900">Cabeçalho e destaque</h2>
        <div class="grid sm:grid-cols-3 gap-4">
            <div>
                <label for="reference_period" class="block text-sm font-medium text-gray-700 mb-1">Período *</label>
                <input type="text" id="reference_period" name="reference_period" required maxlength="30"
                    value="<?= htmlspecialchars($settings['reference_period'] ?? '') ?>" placeholder="2026/2027"
                    class="<?= $input ?>">
            </div>
            <div class="sm:col-span-2">
                <label for="highlight_title" class="block text-sm font-medium text-gray-700 mb-1">Título do destaque</label>
                <input type="text" id="highlight_title" name="highlight_title" maxlength="255"
                    value="<?= htmlspecialchars($settings['highlight_title'] ?? '') ?>" class="<?= $input ?>">
            </div>
            <div>
                <label for="highlight_amount" class="block text-sm font-medium text-gray-700 mb-1">Valor do destaque (R$)</label>
                <input type="text" inputmode="decimal" data-money id="highlight_amount" name="highlight_amount"
                    value="<?= htmlspecialchars(FeeSchedule::formatAmount($settings['highlight_amount'] ?? null)) ?>"
                    class="<?= $input ?> text-right">
            </div>
            <div class="sm:col-span-2">
                <label for="highlight_note" class="block text-sm font-medium text-gray-700 mb-1">Descrição do destaque</label>
                <input type="text" id="highlight_note" name="highlight_note" maxlength="500"
                    value="<?= htmlspecialchars($settings['highlight_note'] ?? '') ?>" class="<?= $input ?>">
            </div>
        </div>
    </div>

    <!-- Seções -->
    <div id="sections" class="space-y-6"></div>

    <button type="button" id="addSection"
        class="inline-flex items-center gap-2 border border-dashed border-slate-400 hover:border-red-700 hover:text-red-700 text-slate-600 text-sm font-semibold px-4 py-2 rounded-lg transition">
        + Adicionar seção
    </button>

    <!-- Condições gerais -->
    <div class="bg-white rounded-lg shadow p-6">
        <label for="general_notes" class="block font-semibold text-slate-900 mb-1">Condições e prazos</label>
        <p class="text-xs text-gray-500 mb-2">Um item por linha (validade dos valores, negociações, reparcelamento etc.).</p>
        <textarea id="general_notes" name="general_notes" rows="5" class="<?= $input ?>"><?= htmlspecialchars($settings['general_notes'] ?? '') ?></textarea>
    </div>

    <div class="flex flex-col sm:flex-row gap-3">
        <button type="submit" <?= $available ? '' : 'disabled' ?>
            class="bg-red-700 hover:bg-red-800 text-white font-semibold py-2 px-6 rounded-lg transition disabled:opacity-50">
            Salvar
        </button>
        <a href="/fgkirs-admin"
            class="text-center bg-gray-200 hover:bg-gray-300 text-gray-800 font-semibold py-2 px-6 rounded-lg transition">Cancelar</a>
    </div>
    <p class="text-xs text-gray-500">Itens e seções removidos só deixam de existir quando você clica em Salvar.</p>
</form>

<template id="sectionTpl">
    <div class="bg-white rounded-lg shadow p-6" data-section>
        <input type="hidden" data-f="id">
        <div class="flex items-start gap-3 mb-4">
            <div class="flex-1">
                <label class="block text-sm font-medium text-gray-700 mb-1">Título da seção *</label>
                <input type="text" data-f="title" maxlength="255" class="<?= $input ?>">
            </div>
            <button type="button" data-remove-section title="Excluir seção" aria-label="Excluir seção"
                class="mt-7 p-2 rounded-lg text-red-700 hover:bg-red-50 transition"><?= $trash ?></button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs uppercase tracking-wider text-slate-500 text-left">
                        <th class="pb-2 font-semibold">Descrição</th>
                        <th class="pb-2 px-2 font-semibold w-32 text-right">FGKIRS (R$)</th>
                        <th class="pb-2 px-2 font-semibold w-32 text-right">CBKI (R$)</th>
                        <th class="pb-2 w-10"></th>
                    </tr>
                </thead>
                <tbody data-items class="align-top"></tbody>
            </table>
        </div>

        <button type="button" data-add-item
            class="mt-2 text-sm font-semibold text-slate-600 hover:text-red-700 transition">+ Adicionar item</button>

        <div class="grid sm:grid-cols-2 gap-4 mt-5 pt-5 border-t border-slate-100">
            <label class="flex items-center gap-3 text-sm text-gray-700 cursor-pointer">
                <input type="checkbox" data-f="show_total" value="1"
                    class="w-4 h-4 rounded border-gray-300 text-red-700 focus:ring-red-700">
                Exibir coluna Total (FGKIRS + CBKI)
            </label>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Observações da seção <span class="text-gray-400 font-normal">(uma por linha)</span></label>
                <textarea data-f="notes" rows="3" class="<?= $input ?>"></textarea>
            </div>
        </div>
    </div>
</template>

<template id="itemTpl">
    <tr data-item>
        <td class="pb-2">
            <input type="hidden" data-f="id">
            <input type="text" data-f="label" maxlength="255" placeholder="Descrição do item" class="<?= $input ?>">
        </td>
        <td class="pb-2 px-2"><input type="text" inputmode="decimal" data-money data-f="fgkirs" class="<?= $input ?> text-right"></td>
        <td class="pb-2 px-2"><input type="text" inputmode="decimal" data-money data-f="cbki" class="<?= $input ?> text-right"></td>
        <td class="pb-2">
            <button type="button" data-remove-item title="Excluir item" aria-label="Excluir item"
                class="p-2 rounded-lg text-red-700 hover:bg-red-50 transition"><?= $trash ?></button>
        </td>
    </tr>
</template>

<script>
    (function () {
        const initial = <?= json_encode(array_map(fn ($s) => [
            'id'         => (int) $s['id'],
            'title'      => $s['title'],
            'show_total' => (bool) $s['show_total'],
            'notes'      => $s['notes'] ?? '',
            'items'      => array_map(fn ($i) => [
                'id'     => (int) $i['id'],
                'label'  => $i['label'],
                'fgkirs' => FeeSchedule::formatAmount($i['fgkirs_amount']),
                'cbki'   => FeeSchedule::formatAmount($i['cbki_amount']),
            ], $s['items']),
        ], $sections), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

        const wrap = document.getElementById('sections');
        const sectionTpl = document.getElementById('sectionTpl');
        const itemTpl = document.getElementById('itemTpl');
        let sIdx = 0;

        const confirmText = (what) =>
            'Esta ação é irreversível e não poderá ser desfeita. Você tem certeza que deseja excluir ' + what + '?';

        function setName(el, name) { el.name = name; }

        function renumberItems(sectionEl, sId) {
            sectionEl.querySelectorAll('[data-item]').forEach((row, j) => {
                row.querySelectorAll('[data-f]').forEach(f => setName(f, `sections[${sId}][items][${j}][${f.dataset.f}]`));
            });
        }

        function addItem(sectionEl, sId, data = {}) {
            const row = itemTpl.content.firstElementChild.cloneNode(true);
            row.querySelector('[data-f=id]').value = data.id || '';
            row.querySelector('[data-f=label]').value = data.label || '';
            row.querySelector('[data-f=fgkirs]').value = data.fgkirs || '';
            row.querySelector('[data-f=cbki]').value = data.cbki || '';
            row.querySelector('[data-remove-item]').addEventListener('click', () => {
                const label = row.querySelector('[data-f=label]').value.trim();
                if (!confirm(confirmText(label ? 'o item "' + label + '"' : 'este item'))) return;
                row.remove();
                renumberItems(sectionEl, sId);
            });
            sectionEl.querySelector('[data-items]').appendChild(row);
            renumberItems(sectionEl, sId);
            return row;
        }

        function addSection(data = {}) {
            const sId = sIdx++;
            const el = sectionTpl.content.firstElementChild.cloneNode(true);
            const setF = (k, fn) => { const f = el.querySelector(`[data-f=${k}]`); setName(f, `sections[${sId}][${k}]`); fn(f); };
            setF('id', f => f.value = data.id || '');
            setF('title', f => f.value = data.title || '');
            setF('show_total', f => f.checked = !!data.show_total);
            setF('notes', f => f.value = data.notes || '');

            el.querySelector('[data-add-item]').addEventListener('click', () => addItem(el, sId).querySelector('[data-f=label]').focus());
            el.querySelector('[data-remove-section]').addEventListener('click', () => {
                const title = el.querySelector('[data-f=title]').value.trim();
                const msg = confirmText(title ? 'a seção "' + title + '" e todos os seus itens' : 'esta seção e todos os seus itens');
                if (confirm(msg)) el.remove();
            });

            wrap.appendChild(el);
            (data.items || []).forEach(i => addItem(el, sId, i));
            return el;
        }

        initial.forEach(addSection);
        document.getElementById('addSection').addEventListener('click', () => {
            const el = addSection({ items: [{}] });
            el.querySelector('[data-f=title]').focus();
        });

        // Máscara de moeda pt-BR: só dígitos e vírgula enquanto digita, 2 casas ao sair do campo
        document.getElementById('feeForm').addEventListener('input', e => {
            if (e.target.matches('[data-money]')) e.target.value = e.target.value.replace(/[^\d.,]/g, '');
        });
        document.getElementById('feeForm').addEventListener('focusout', e => {
            if (!e.target.matches('[data-money]')) return;
            const raw = e.target.value.trim();
            if (raw === '') return;
            const n = parseFloat(raw.includes(',') ? raw.replace(/\./g, '').replace(',', '.') : raw);
            if (!isNaN(n)) e.target.value = n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        });
    })();
</script>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
