<?php
/**
 * @var array $settings @var array $rules code => fee item id @var array $codes code => label @var array $feeItems
 */
use Domain\Finance\PixPayload;
use Helpers\Csrf;
use Models\FeeSchedule;

require_once __DIR__ . '/../layout/header.php';

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent';
$keyTypes = ['cnpj' => 'CNPJ', 'cpf' => 'CPF', 'email' => 'E-mail', 'phone' => 'Celular', 'random' => 'Chave aleatória'];
$hints = [
    'certificate'            => 'Cobrado a cada certificado gerado.',
    'certificate_copy'       => 'Quando o atleta já tem certificado da mesma graduação. Sem item: usa o valor do certificado.',
    'annual_black_belt'      => 'Cobrança anual por atleta faixa preta ativo (botão "Lançar anuidades" no Financeiro). Sugestão: Anuidade Faixa Preta.',
    'annual_brown_belt'      => 'Cobrança anual por atleta faixa marrom ativo. Sugestão: Anuidade Faixa Marrom.',
];

$keyValue = $settings['pix_key'] ?? '';
if ($keyValue !== '' && !empty($settings['pix_key_type'])) {
    $keyValue = PixPayload::displayKey($keyValue, $settings['pix_key_type']);
}
?>

<div class="mb-6">
    <a href="/fgkirs-admin/finance" class="text-sm text-red-700 hover:underline">← Financeiro</a>
    <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Configurações do Financeiro</h1>
    <p class="text-sm text-slate-500 mt-1">Chave Pix que aparece para os dojos e quais itens da <a href="/fgkirs-admin/fees" class="text-red-700 hover:underline">Tabela de Custas</a> são cobrados automaticamente.</p>
</div>

<form method="POST" action="/fgkirs-admin/finance/settings" class="max-w-3xl space-y-6">
    <?= Csrf::field() ?>

    <div class="bg-white rounded-xl shadow-sm p-6 space-y-4">
        <h2 class="font-semibold text-slate-900">Pix da Federação</h2>
        <div class="grid sm:grid-cols-3 gap-4">
            <div>
                <label for="pix_key_type" class="block text-sm font-medium text-gray-700 mb-1">Tipo de chave *</label>
                <select id="pix_key_type" name="pix_key_type" required class="<?= $input ?>">
                    <?php foreach ($keyTypes as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($settings['pix_key_type'] ?? 'cnpj') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label for="pix_key" class="block text-sm font-medium text-gray-700 mb-1">Chave Pix *</label>
                <input type="text" id="pix_key" name="pix_key" required maxlength="100" value="<?= $e($keyValue) ?>" class="<?= $input ?>">
            </div>
            <div class="sm:col-span-2">
                <label for="pix_receiver_name" class="block text-sm font-medium text-gray-700 mb-1">Nome do recebedor *</label>
                <input type="text" id="pix_receiver_name" name="pix_receiver_name" required maxlength="60" value="<?= $e($settings['pix_receiver_name'] ?? '') ?>" class="<?= $input ?>">
                <p class="text-xs text-gray-500 mt-1">No QR Code vão até 25 letras, sem acento.</p>
            </div>
            <div>
                <label for="pix_city" class="block text-sm font-medium text-gray-700 mb-1">Cidade *</label>
                <input type="text" id="pix_city" name="pix_city" required maxlength="40" value="<?= $e($settings['pix_city'] ?? '') ?>" class="<?= $input ?>">
            </div>
        </div>
        <div>
            <label for="payment_instructions" class="block text-sm font-medium text-gray-700 mb-1">Instruções para os dojos</label>
            <textarea id="payment_instructions" name="payment_instructions" rows="3" maxlength="1000" class="<?= $input ?>"><?= $e($settings['payment_instructions'] ?? '') ?></textarea>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm p-6 space-y-4">
        <div>
            <h2 class="font-semibold text-slate-900">Cobranças automáticas</h2>
            <p class="text-sm text-slate-500">O valor vem do item escolhido (FGKIRS + CBKI). Mudou o preço na Tabela de Custas, muda aqui também; o que já foi lançado não muda.</p>
        </div>
        <?php foreach ($codes as $code => $label): ?>
            <div>
                <label for="rule_<?= $e($code) ?>" class="block text-sm font-medium text-gray-700 mb-1"><?= $e($label) ?></label>
                <select id="rule_<?= $e($code) ?>" name="rules[<?= $e($code) ?>]" class="<?= $input ?>">
                    <option value="">— Sem item<?= $code === 'certificate' ? ' (não cobra)' : '' ?> —</option>
                    <?php $section = null; ?>
                    <?php foreach ($feeItems as $item): ?>
                        <?php if ($section !== $item['section_title']): ?>
                            <?= $section !== null ? '</optgroup>' : '' ?>
                            <optgroup label="<?= $e($item['section_title']) ?>">
                            <?php $section = $item['section_title']; ?>
                        <?php endif; ?>
                        <?php $total = FeeSchedule::total($item); ?>
                        <option value="<?= (int) $item['id'] ?>" <?= ($rules[$code] ?? null) === (int) $item['id'] ? 'selected' : '' ?>>
                            <?= $e($item['label']) ?> — <?= $e($total !== null ? 'R$ ' . number_format($total, 2, ',', '.') : 'sem valor') ?>
                        </option>
                    <?php endforeach; ?>
                    <?= $section !== null ? '</optgroup>' : '' ?>
                </select>
                <p class="text-xs text-gray-500 mt-1"><?= $e($hints[$code] ?? '') ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="flex gap-3">
        <button type="submit" class="bg-red-700 hover:bg-red-800 text-white font-semibold py-2 px-6 rounded-lg transition">Salvar</button>
        <a href="/fgkirs-admin/finance" class="bg-gray-200 hover:bg-gray-300 text-gray-800 font-semibold py-2 px-6 rounded-lg transition">Cancelar</a>
    </div>
</form>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
