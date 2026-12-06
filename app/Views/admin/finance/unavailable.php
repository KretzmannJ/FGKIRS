<?php
use Helpers\Auth;

require_once __DIR__ . '/../layout/header.php';
?>

<h1 class="text-2xl sm:text-3xl font-bold text-slate-900 mb-4">Financeiro</h1>
<div class="rounded-lg bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 text-sm max-w-2xl">
    <?php if (Auth::isAdmin()): ?>
        O módulo Financeiro ainda não foi instalado no banco. Aplique a migration <code>015_finance</code>
        (<code>database/manual/15_financeiro.sql</code> no phpMyAdmin).
    <?php else: ?>
        O Financeiro estará disponível em breve.
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
