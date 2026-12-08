<?php

namespace Controllers\Admin;

use Controllers\Controller;
use Domain\Finance\ChargeCategory;
use Domain\Finance\ChargeRules;
use Domain\Finance\ChargeStatus;
use Domain\Finance\PaymentStatus;
use Helpers\Auth;
use Helpers\Csrf;
use Helpers\DojoScope;
use Helpers\Format;
use Helpers\PaymentReceipt;
use Repositories\FinanceRepository;
use Services\FinanceService;

/**
 * Finance: the sensei sees and pays the own dojo's ledger; the president sees every dojo,
 * confirms or rejects payments, writes charges off and configures Pix and prices.
 * The dojo always comes from the session for the sensei; ?dojo= is honoured only for the admin.
 */
class FinanceController extends Controller
{
    private const STATUS_FILTERS = [
        'open'      => [ChargeStatus::PENDING, ChargeStatus::IN_REVIEW],
        'pending'   => [ChargeStatus::PENDING],
        'in_review' => [ChargeStatus::IN_REVIEW],
        'paid'      => [ChargeStatus::PAID],
        'cancelled' => [ChargeStatus::CANCELLED],
        'all'       => [],
    ];

    public function __construct(
        private FinanceService $service = new FinanceService(),
        private FinanceRepository $finance = new FinanceRepository()
    ) {
    }

    public function index(): void
    {
        $this->guard();

        if (!$this->service->available()) {
            $this->view('admin/finance/unavailable', ['pageTitle' => 'Financeiro']);
            return;
        }

        $dojoId = $this->dojoFromQuery();

        if ($dojoId === null) {
            Auth::isAdmin() ? $this->overview() : DojoScope::deny('Seu usuário não está vinculado a um dojo.');
            return;
        }

        $this->ledger($dojoId);
    }

    /** JSON for the payment box: total and Pix payload of the selected charges. */
    public function pix(): void
    {
        $this->guardJson();
        $dojoId = $this->dojoFromQuery() ?? $this->jsonFail('Dojo não informado.', 422);

        try {
            $this->json(['ok' => true] + $this->service->pixForCharges($dojoId, (array) ($_GET['ids'] ?? [])));
        } catch (\DomainException $e) {
            $this->jsonFail($e->getMessage(), 422);
        }
    }

    public function submit(): void
    {
        $this->guardJson();
        $this->csrfJson();

        $dojoId = Auth::isAdmin()
            ? ((int) ($_POST['dojo_id'] ?? 0) ?: $this->jsonFail('Dojo não informado.', 422))
            : (DojoScope::senseiDojoId() ?? $this->jsonFail('Seu usuário não está vinculado a um dojo.', 403));

        try {
            $paymentId = $this->service->submitPayment(
                $dojoId,
                (array) ($_POST['charge_ids'] ?? []),
                $_FILES['receipt'] ?? null,
                (string) ($_POST['notes'] ?? ''),
                (int) Auth::id()
            );
        } catch (\DomainException $e) {
            $this->jsonFail($e->getMessage(), 422);
        } catch (\Throwable $e) {
            error_log('FinanceController::submit error: ' . $e->getMessage());
            $this->jsonFail('Não foi possível enviar o pagamento. Tente novamente.', 500);
        }

        $_SESSION['success'] = 'Pagamento enviado! A Federação vai conferir o comprovante e confirmar.';
        $this->json(['ok' => true, 'url' => '/fgkirs-admin/finance/payments/' . $paymentId]);
    }

    public function payment(int $id): void
    {
        $this->guard();
        $payment = $this->scopedPayment($id);

        $this->view('admin/finance/payment', [
            'payment'   => $payment,
            'charges'   => $this->finance->paymentCharges($id),
            'pageTitle' => 'Pagamento #' . $id,
        ]);
    }

    /** Streams the receipt; inline so PDFs and images open in the browser tab. */
    public function receipt(int $id): void
    {
        $this->guard();
        $payment = $this->scopedPayment($id);
        $path    = $payment['receipt_file'] ? PaymentReceipt::path($payment['receipt_file']) : null;

        if ($path === null) {
            http_response_code(404);
            echo 'Comprovante não encontrado.';
            exit;
        }

        $download = 'comprovante-pagamento-' . $id . '.' . pathinfo($payment['receipt_file'], PATHINFO_EXTENSION);

        header('Content-Type: ' . PaymentReceipt::contentType($payment['receipt_file']));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="' . $download . '"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public function confirm(int $id): void
    {
        $this->adminAction($id, fn () => $this->service->confirmPayment($id, (int) Auth::id(), (string) ($_POST['review_notes'] ?? '')), 'Pagamento confirmado. Os itens foram marcados como pagos.');
    }

    public function reject(int $id): void
    {
        $this->adminAction($id, fn () => $this->service->rejectPayment($id, (int) Auth::id(), (string) ($_POST['review_notes'] ?? '')), 'Pagamento recusado. Os itens voltaram a ficar em aberto para o dojo.');
    }

    public function confirmCharge(int $id, int $chargeId): void
    {
        $this->adminAction($id, fn () => $this->service->reviewCharge($id, $chargeId, PaymentStatus::CONFIRMED, (int) Auth::id()), 'Item confirmado e marcado como pago.');
    }

    public function rejectCharge(int $id, int $chargeId): void
    {
        $this->adminAction($id, fn () => $this->service->reviewCharge($id, $chargeId, PaymentStatus::REJECTED, (int) Auth::id(), (string) ($_POST['review_notes'] ?? '')), 'Item recusado. Voltou a ficar em aberto para o dojo.');
    }

    public function cancelCharge(int $id): void
    {
        $this->guardAdmin();
        $back = $this->safeBack();

        if (!$this->csrfOk()) {
            $this->flashBack('error', 'Sessão expirada. Recarregue a página e tente novamente.', $back);
        }

        try {
            $this->service->cancelCharge($id, (int) Auth::id(), (string) ($_POST['reason'] ?? ''));
        } catch (\DomainException $e) {
            $this->flashBack('error', $e->getMessage(), $back);
        } catch (\Throwable $e) {
            error_log('FinanceController::cancelCharge error: ' . $e->getMessage());
            $this->flashBack('error', 'Não foi possível cancelar a cobrança. Tente novamente.', $back);
        }

        $this->flashBack('success', 'Cobrança cancelada.', $back);
    }

    public function settleCharge(int $id): void
    {
        $this->guardAdmin();
        $back = $this->safeBack();

        if (!$this->csrfOk()) {
            $this->flashBack('error', 'Sessão expirada. Recarregue a página e tente novamente.', $back);
        }

        try {
            $this->service->settleManually($id, (int) Auth::id(), (string) ($_POST['notes'] ?? ''));
        } catch (\DomainException $e) {
            $this->flashBack('error', $e->getMessage(), $back);
        } catch (\Throwable $e) {
            error_log('FinanceController::settleCharge error: ' . $e->getMessage());
            $this->flashBack('error', 'Não foi possível dar baixa. Tente novamente.', $back);
        }

        $this->flashBack('success', 'Baixa registrada: a cobrança foi marcada como paga.', $back);
    }

    /** President: what belongs to the CBKI in the payments received in a period (?year=, optional ?csv=1). */
    public function cbki(): void
    {
        $this->guardAdmin();

        if (!$this->service->available()) {
            $this->view('admin/finance/unavailable', ['pageTitle' => 'Financeiro']);
            return;
        }

        $year = (int) ($_GET['year'] ?? date('Y'));
        if ($year < 2020 || $year > (int) date('Y') + 1) {
            $year = (int) date('Y');
        }

        $rows = $this->finance->cbkiShare($year . '-01-01', ($year + 1) . '-01-01');

        if (!empty($_GET['csv'])) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="repasse-cbki-' . $year . '.csv"');
            header('X-Content-Type-Options: nosniff');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Dojo', 'Tipo', 'Itens', 'FGKIRS', 'CBKI', 'Total'], ';');
            foreach ($rows as $r) {
                // Neutralize spreadsheet formula injection.
                $dojo = preg_match('/^[=+\-@\t\r]/', (string) $r['dojo_name']) ? "'" . $r['dojo_name'] : $r['dojo_name'];
                fputcsv($out, [$dojo, ChargeCategory::label($r['category']), $r['n'], number_format((float) $r['fgkirs'], 2, ',', ''), number_format((float) $r['cbki'], 2, ',', ''), number_format((float) $r['total'], 2, ',', '')], ';');
            }
            fclose($out);
            exit;
        }

        $this->view('admin/finance/cbki', ['year' => $year, 'rows' => $rows, 'pageTitle' => 'Repasse CBKI ' . $year]);
    }

    /** President: preview of who would be charged the annual fee of a year. */
    public function annual(): void
    {
        $this->guardAdmin();

        if (!$this->service->available()) {
            $this->view('admin/finance/unavailable', ['pageTitle' => 'Financeiro']);
            return;
        }

        $year = (int) ($_GET['year'] ?? date('Y'));

        try {
            $preview = $this->service->previewAnnualFees($year);
        } catch (\DomainException $e) {
            $this->flashBack('error', $e->getMessage(), '/fgkirs-admin/finance');
        }

        $this->view('admin/finance/annual', ['preview' => $preview, 'pageTitle' => 'Lançar anuidades ' . $year]);
    }

    public function launchAnnual(): void
    {
        $this->guardAdmin();
        $year = (int) ($_POST['year'] ?? 0);
        $back = '/fgkirs-admin/finance/annual?year=' . $year;

        if (!$this->csrfOk()) {
            $this->flashBack('error', 'Sessão expirada. Recarregue a página e tente novamente.', $back);
        }

        try {
            $created = $this->service->launchAnnualFees($year, (int) Auth::id());
        } catch (\DomainException $e) {
            $this->flashBack('error', $e->getMessage(), $back);
        } catch (\Throwable $e) {
            error_log('FinanceController::launchAnnual error: ' . $e->getMessage());
            $this->flashBack('error', 'Não foi possível lançar as anuidades. Tente novamente.', $back);
        }

        $this->flashBack('success', $created === 0
            ? 'Nenhuma anuidade nova: todas já estavam lançadas para ' . $year . '.'
            : Format::plural($created, 'anuidade lançada', 'anuidades lançadas') . ' para ' . $year . ' nos Financeiros dos dojos.', $back);
    }

    public function settings(): void
    {
        $this->guardAdmin();

        if (!$this->service->available()) {
            $this->view('admin/finance/unavailable', ['pageTitle' => 'Financeiro']);
            return;
        }

        $this->view('admin/finance/settings', [
            'settings'  => $this->finance->settings(),
            'rules'     => $this->finance->rules(),
            'codes'     => ChargeRules::codes(),
            'feeItems'  => $this->finance->feeItems(),
            'pageTitle' => 'Configurações do Financeiro',
        ]);
    }

    public function saveSettings(): void
    {
        $this->guardAdmin();
        $back = '/fgkirs-admin/finance/settings';

        if (!$this->csrfOk()) {
            $this->flashBack('error', 'Sessão expirada. Recarregue a página e tente novamente.', $back);
        }

        try {
            $this->service->saveSettings($_POST, (array) ($_POST['rules'] ?? []), (int) Auth::id());
        } catch (\DomainException $e) {
            $this->flashBack('error', $e->getMessage(), $back);
        } catch (\Throwable $e) {
            error_log('FinanceController::saveSettings error: ' . $e->getMessage());
            $this->flashBack('error', 'Não foi possível salvar as configurações. Tente novamente.', $back);
        }

        $this->flashBack('success', 'Configurações do Financeiro salvas.', $back);
    }

    // ------------------------------------------------------------------ screens

    private function ledger(int $dojoId): void
    {
        $dojoName = $this->finance->dojoName($dojoId) ?? DojoScope::deny('Dojo não encontrado.');

        $inUse = $this->finance->categoriesInUse($dojoId);
        $tabs  = ChargeCategory::tabs($inUse);
        $tab   = (string) ($_GET['tab'] ?? array_key_first($tabs));
        if ($tab !== 'payments' && !isset($tabs[$tab])) {
            $tab = array_key_first($tabs);
        }

        $statusKey = (string) ($_GET['status'] ?? 'open');
        if (!isset(self::STATUS_FILTERS[$statusKey])) {
            $statusKey = 'open';
        }

        $this->view('admin/finance/ledger', [
            'dojoId'      => $dojoId,
            'dojoName'    => $dojoName,
            'tabs'        => $tabs,
            'tab'         => $tab,
            'statusKey'   => $statusKey,
            'charges'     => $tab === 'payments' ? [] : $this->finance->charges($dojoId, $tab, self::STATUS_FILTERS[$statusKey]),
            'payments'    => $tab === 'payments' ? $this->finance->payments($dojoId) : [],
            'totals'      => $this->finance->totalsByStatus($dojoId),
            'tabTotals'   => $tab === 'payments' ? [] : $this->finance->totalsByStatus($dojoId, $tab),
            'pix'         => $this->service->pix(),
            'pageTitle'   => 'Financeiro – ' . $dojoName,
        ]);
    }

    private function overview(): void
    {
        $year = (int) ($_GET['year'] ?? date('Y'));
        if ($year < 2020 || $year > (int) date('Y') + 1) {
            $year = (int) date('Y');
        }

        $this->view('admin/finance/overview', [
            'year'            => $year,
            'balances'        => $this->finance->dojoBalances(),
            'awaiting'        => $this->finance->payments(null, [PaymentStatus::SUBMITTED, PaymentStatus::AWAITING_GATEWAY]),
            'recentPayments'  => $this->finance->payments(null, [PaymentStatus::CONFIRMED, PaymentStatus::REJECTED], 20),
            'paidByCategory'  => $this->finance->paidByCategory($year . '-01-01', ($year + 1) . '-01-01'),
            'totals'          => $this->finance->totalsByStatus(null),
            'pix'             => $this->service->pix(),
            'pageTitle'       => 'Financeiro',
        ]);
    }

    // ------------------------------------------------------------------ guards

    /** Admin: ?dojo=ID (null = overview). Sensei: always the session dojo. */
    private function dojoFromQuery(): ?int
    {
        if (Auth::isAdmin()) {
            $id = (int) ($_GET['dojo'] ?? 0);
            return $id > 0 ? $id : null;
        }

        return DojoScope::senseiDojoId();
    }

    private function scopedPayment(int $id): array
    {
        $payment = $this->service->available() ? $this->finance->findPayment($id) : null;

        if ($payment === null) {
            DojoScope::deny();
        }

        DojoScope::assertDojo((int) $payment['dojo_id']);

        return $payment;
    }

    private function adminAction(int $id, callable $action, string $success): void
    {
        $this->guardAdmin();
        $back = '/fgkirs-admin/finance/payments/' . $id;

        if (!$this->csrfOk()) {
            $this->flashBack('error', 'Sessão expirada. Recarregue a página e tente novamente.', $back);
        }

        try {
            $action();
        } catch (\DomainException $e) {
            $this->flashBack('error', $e->getMessage(), $back);
        } catch (\Throwable $e) {
            error_log('FinanceController admin action error: ' . $e->getMessage());
            $this->flashBack('error', 'Não foi possível concluir a ação. Tente novamente.', $back);
        }

        $this->flashBack('success', $success, $back);
    }

    private function guard(): void
    {
        if (!Auth::check() || !Auth::authorize(['admin', 'sensei'])) {
            $this->redirect('/fgkirs-admin');
        }
    }

    private function guardAdmin(): void
    {
        if (!Auth::check() || !Auth::isAdmin()) {
            $this->redirect('/fgkirs-admin');
        }
    }

    private function guardJson(): void
    {
        if (!Auth::check() || !Auth::authorize(['admin', 'sensei'])) {
            $this->jsonFail('Acesso negado.', 403);
        }
    }

    /** Array/other types in csrf_token would be a TypeError in Csrf::validate(?string). */
    private function csrfOk(): bool
    {
        $token = $_POST['csrf_token'] ?? null;

        return is_string($token) && Csrf::validate($token);
    }

    private function csrfJson(): void
    {
        if (!$this->csrfOk()) {
            $this->jsonFail('Sessão expirada. Recarregue a página e tente novamente.', 419);
        }
    }

    private function jsonFail(string $message, int $status): never
    {
        $this->json(['ok' => false, 'message' => $message], $status);
        exit;
    }

    /** Only same-app finance paths are accepted as "back" targets (no open redirect). */
    private function safeBack(): string
    {
        $back = (string) ($_POST['back'] ?? '');

        return preg_match('#^/fgkirs-admin/finance(?:[/?][^\s]*)?$#', $back) ? $back : '/fgkirs-admin/finance';
    }

    private function flashBack(string $type, string $message, string $to): never
    {
        $_SESSION[$type] = $message;
        $this->redirect($to);
        exit;
    }
}
