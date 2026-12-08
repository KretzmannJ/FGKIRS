<?php

namespace Services;

use Core\Database;
use Domain\Finance\BeltClass;
use Domain\Finance\ChargeRules;
use Domain\Finance\ChargeStatus;
use Domain\Finance\PaymentStatus;
use Domain\Finance\PixPayload;
use Helpers\Format;
use Helpers\PaymentReceipt;
use Repositories\FinanceRepository;

/**
 * Dojo ledger: charges are born where the debt is born (certificate issuing today; championship
 * entries and annual fees later, through recordCharge), the dojo pays several at once with one
 * receipt, and the president confirms or rejects. Dojo scope is checked by the caller (controller)
 * and re-checked here against the rows themselves.
 */
class FinanceService
{
    public const SOURCE_CERTIFICATE = 'athlete_certificate';

    private const MAX_CHARGES_PER_PAYMENT = 500;

    private ?bool $available = null;

    public function __construct(private FinanceRepository $finance = new FinanceRepository())
    {
    }

    public function available(): bool
    {
        return $this->available ??= $this->finance->tablesExist();
    }

    // ------------------------------------------------------------------ pricing

    /**
     * Price of an automatic charge, or null when Finance is not installed or nothing is bound
     * (or the bound item costs zero): then the action proceeds without a charge.
     *
     * @return array{code: string, fee_item_id: int, item_label: string, fgkirs: float, cbki: float, total: float}|null
     */
    public function quote(string $code): ?array
    {
        if (!$this->available()) {
            return null;
        }

        $resolved = ChargeRules::resolve($code, $this->finance->boundItems());
        if ($resolved === null) {
            return null;
        }

        $amounts = ChargeRules::amounts($resolved['item']);
        if ($amounts['total'] <= 0) {
            return null;
        }

        return [
            'code'        => $code,
            'fee_item_id' => (int) $resolved['item']['id'],
            'item_label'  => (string) $resolved['item']['label'],
        ] + $amounts;
    }

    /**
     * Generic entry point for every debt. Must run inside the caller's transaction when the debt
     * is born together with another row (the certificate, the registration...).
     *
     * @param array $quote from quote()
     */
    public function recordCharge(
        int $dojoId,
        array $quote,
        string $description,
        ?string $sourceType,
        ?int $sourceId,
        ?int $athleteId,
        ?int $userId,
        ?string $waivedReason = null
    ): int {
        return $this->finance->insertCharge([
            'dojo_id'       => $dojoId,
            'category'      => ChargeRules::category($quote['code']),
            'charge_code'   => $quote['code'],
            'source_type'   => $sourceType,
            'source_id'     => $sourceId,
            'athlete_id'    => $athleteId,
            'description'   => mb_substr($description, 0, 255),
            'fee_item_id'   => $quote['fee_item_id'],
            'fgkirs_amount' => number_format($quote['fgkirs'], 2, '.', ''),
            'cbki_amount'   => number_format($quote['cbki'], 2, '.', ''),
            'amount'        => number_format($quote['total'], 2, '.', ''),
            'status'        => $waivedReason === null ? ChargeStatus::PENDING : ChargeStatus::CANCELLED,
            'created_by'    => $userId,
            'cancelled_at'  => $waivedReason === null ? null : date('Y-m-d H:i:s'),
            'cancelled_by'  => $waivedReason === null ? null : $userId,
            'cancel_reason' => $waivedReason,
        ]);
    }

    // ------------------------------------------------------------------ certificate hooks

    /**
     * Runs inside the certificate delete transaction, with the charge row locked.
     * The dojo deleting a certificate never writes its debt off (the paper may already be printed):
     * a pending charge stays pending and only the president can cancel it. Once a receipt was sent
     * or confirmed, only the president can delete the certificate.
     *
     * @throws \DomainException
     */
    public function beforeCertificateDelete(int $certificateId, int $userId, bool $isAdmin): void
    {
        if (!$this->available()) {
            return;
        }

        $charge = $this->finance->chargeBySource(self::SOURCE_CERTIFICATE, $certificateId, true);
        if ($charge === null) {
            return;
        }

        if (!$isAdmin && in_array($charge['status'], [ChargeStatus::IN_REVIEW, ChargeStatus::PAID], true)) {
            throw new \DomainException('Este certificado já tem pagamento enviado à Federação e não pode ser excluído pelo dojo. Fale com o Presidente.');
        }

        if ($isAdmin && $charge['status'] === ChargeStatus::PENDING) {
            $this->finance->cancelCharge((int) $charge['id'], $userId, 'Certificado excluído pelo Presidente');
        }
    }

    // ------------------------------------------------------------------ payments

    /**
     * The dojo pays a batch of pending charges with one receipt.
     *
     * @param int[] $chargeIds
     * @throws \DomainException message for the user
     */
    public function submitPayment(int $dojoId, array $chargeIds, ?array $receipt, string $notes, int $userId): int
    {
        $this->assertAvailable();

        $chargeIds = array_values(array_unique(array_filter(array_map('intval', $chargeIds), fn ($id) => $id > 0)));
        if ($chargeIds === []) {
            throw new \DomainException('Selecione ao menos um item para pagar.');
        }
        if (count($chargeIds) > self::MAX_CHARGES_PER_PAYMENT) {
            throw new \DomainException('Selecione no máximo ' . self::MAX_CHARGES_PER_PAYMENT . ' itens por pagamento.');
        }

        $notes = trim($notes);
        if (mb_strlen($notes) > 1000) {
            throw new \DomainException('As observações podem ter no máximo 1000 caracteres.');
        }

        if ($error = PaymentReceipt::validate($receipt)) {
            throw new \DomainException($error);
        }

        $file = PaymentReceipt::store($receipt);
        $pdo  = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $charges = $this->finance->lockCharges($chargeIds);

            if (count($charges) !== count($chargeIds)) {
                throw new \DomainException('Algum item selecionado não foi encontrado. Recarregue a página.');
            }

            foreach ($charges as $charge) {
                if ((int) $charge['dojo_id'] !== $dojoId) {
                    throw new \DomainException('Algum item selecionado não pertence a este dojo.');
                }
                if ($charge['status'] !== ChargeStatus::PENDING) {
                    throw new \DomainException('"' . $charge['description'] . '" já está ' . mb_strtolower(ChargeStatus::label($charge['status'])) . '. Recarregue a página.');
                }
            }

            $paymentId = $this->finance->insertPayment([
                'dojo_id'               => $dojoId,
                'amount'                => number_format(ChargeRules::sum(array_column($charges, 'amount')), 2, '.', ''),
                'method'                => 'pix_manual',
                'status'                => PaymentStatus::SUBMITTED,
                'receipt_file'          => $file,
                'receipt_original_name' => mb_substr(basename((string) ($receipt['name'] ?? 'comprovante')), 0, 255),
                'notes'                 => $notes !== '' ? $notes : null,
                'submitted_by'          => $userId,
            ]);

            foreach ($charges as $charge) {
                $this->finance->linkCharge($paymentId, (int) $charge['id'], (string) $charge['amount']);
            }

            $this->finance->setChargeStatus($chargeIds, ChargeStatus::IN_REVIEW);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            PaymentReceipt::delete($file);
            throw $e;
        }

        error_log(sprintf('Payment %d submitted by user %d for dojo %d (%d charges)', $paymentId, $userId, $dojoId, count($chargeIds)));

        return $paymentId;
    }

    /** @throws \DomainException */
    public function confirmPayment(int $paymentId, int $adminId, string $notes = ''): void
    {
        $this->review($paymentId, PaymentStatus::CONFIRMED, $adminId, trim($notes));
    }

    /** @throws \DomainException */
    public function rejectPayment(int $paymentId, int $adminId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \DomainException('Informe o motivo da recusa: o dojo verá essa mensagem.');
        }

        $this->review($paymentId, PaymentStatus::REJECTED, $adminId, $reason);
    }

    /**
     * President's decision on ONE item of a payment (e.g. one athlete's annual fee), leaving the
     * others untouched. Confirm → charge paid; reject → charge back to pending (reason is appended
     * to the payment notes, which the dojo sees). When no item is left in review the payment closes:
     * confirmed if at least one item was paid, rejected otherwise.
     *
     * @throws \DomainException
     */
    public function reviewCharge(int $paymentId, int $chargeId, string $outcome, int $adminId, string $reason = ''): void
    {
        $this->assertAvailable();

        $reason = trim($reason);
        if ($outcome === PaymentStatus::REJECTED && $reason === '') {
            throw new \DomainException('Informe o motivo da recusa: o dojo verá essa mensagem.');
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $payment = $this->finance->findPayment($paymentId, true);
            if ($payment === null) {
                throw new \DomainException('Pagamento não encontrado.');
            }
            if (!PaymentStatus::isReviewable($payment['status'])) {
                throw new \DomainException('Este pagamento já foi ' . mb_strtolower(PaymentStatus::label($payment['status'])) . '.');
            }
            if (!in_array($chargeId, $this->finance->chargeIdsOfPayment($paymentId), true)) {
                throw new \DomainException('Este item não pertence ao pagamento.');
            }

            $charge = $this->finance->lockCharges([$chargeId])[0] ?? null;
            if ($charge === null || $charge['status'] !== ChargeStatus::IN_REVIEW) {
                throw new \DomainException('Este item já foi decidido. Recarregue a página.');
            }

            $next = PaymentStatus::chargeStatusAfter($outcome);
            ChargeStatus::assertMove($charge['status'], $next);
            $this->finance->setChargeStatus([$chargeId], $next);

            if ($outcome === PaymentStatus::REJECTED) {
                $this->finance->appendPaymentNote($paymentId, $charge['description'] . ': ' . $reason);
            }

            $statuses = array_column($this->finance->lockCharges($this->finance->chargeIdsOfPayment($paymentId)), 'status');
            if (!in_array(ChargeStatus::IN_REVIEW, $statuses, true)) {
                $this->finance->closePayment(
                    $paymentId,
                    in_array(ChargeStatus::PAID, $statuses, true) ? PaymentStatus::CONFIRMED : PaymentStatus::REJECTED,
                    $adminId
                );
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        error_log(sprintf('Payment %d charge %d %s by user %d', $paymentId, $chargeId, $outcome, $adminId));
    }

    /**
     * President's write-off of an unpaid charge (charged by mistake, negotiated...).
     *
     * @throws \DomainException
     */
    public function cancelCharge(int $chargeId, int $adminId, string $reason): void
    {
        $this->assertAvailable();

        $reason = trim($reason);
        if ($reason === '') {
            throw new \DomainException('Informe o motivo do cancelamento.');
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $charge = $this->finance->lockCharges([$chargeId])[0] ?? null;
            if ($charge === null) {
                throw new \DomainException('Cobrança não encontrada.');
            }

            ChargeStatus::assertMove($charge['status'], ChargeStatus::CANCELLED);
            $this->finance->cancelCharge($chargeId, $adminId, $reason);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        error_log(sprintf('Charge %d cancelled by user %d (reason: %d chars)', $chargeId, $adminId, mb_strlen($reason)));
    }

    /**
     * President's manual settlement of an unpaid charge (cash, deposit without receipt...).
     * Recorded as a confirmed payment with method "manual" so the accounting stays complete.
     *
     * @throws \DomainException
     */
    public function settleManually(int $chargeId, int $adminId, string $notes): int
    {
        $this->assertAvailable();

        $notes = trim($notes);
        if ($notes === '') {
            throw new \DomainException('Informe como foi pago (ex.: dinheiro, depósito, data).');
        }
        if (mb_strlen($notes) > 500) {
            throw new \DomainException('A observação pode ter no máximo 500 caracteres.');
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $charge = $this->finance->lockCharges([$chargeId])[0] ?? null;
            if ($charge === null) {
                throw new \DomainException('Cobrança não encontrada.');
            }
            if ($charge['status'] !== ChargeStatus::PENDING) {
                throw new \DomainException('Só cobranças em aberto podem receber baixa manual. Esta está ' . mb_strtolower(ChargeStatus::label($charge['status'])) . '.');
            }

            $paymentId = $this->finance->insertPayment([
                'dojo_id'               => (int) $charge['dojo_id'],
                'amount'                => (string) $charge['amount'],
                'method'                => 'manual',
                'status'                => PaymentStatus::CONFIRMED,
                'receipt_file'          => null,
                'receipt_original_name' => null,
                'notes'                 => null,
                'submitted_by'          => $adminId,
            ]);
            $this->finance->reviewPayment($paymentId, PaymentStatus::CONFIRMED, $adminId, $notes);
            $this->finance->linkCharge($paymentId, $chargeId, (string) $charge['amount']);
            $this->finance->setChargeStatus([$chargeId], ChargeStatus::PAID);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        error_log(sprintf('Charge %d settled manually by user %d (payment %d)', $chargeId, $adminId, $paymentId));

        return $paymentId;
    }

    // ------------------------------------------------------------------ annual fees

    /**
     * Who would be charged the annual fee of a year, per dojo, without writing anything.
     *
     * @return array{year: int, quotes: array<string, array|null>, dojos: array, new_count: int, new_total: float, already_count: int, skipped_no_price: int}
     * @throws \DomainException
     */
    public function previewAnnualFees(int $year): array
    {
        $this->assertAvailable();
        $this->assertYear($year);

        $quotes  = $this->annualQuotes();
        $charged = $this->finance->chargedSourceIds($this->annualSourceType($year));
        $dojos   = [];
        $skipped = 0;
        $newCount = 0;
        $newCents = 0;
        $already  = 0;

        foreach ($this->finance->annualCandidates() as $athlete) {
            $class = BeltClass::of($athlete['belt_name'], $athlete['belt_color'], !empty($athlete['is_black_belt']));
            $code  = ChargeRules::annualCode($class);
            if ($code === null) {
                continue;
            }

            $id = (int) $athlete['dojo_id'];
            $dojos[$id] ??= ['dojo_id' => $id, 'dojo_name' => $athlete['dojo_name'], 'black' => 0, 'brown' => 0, 'already' => 0, 'new_total' => 0.0, 'athletes' => []];

            if (isset($charged[(int) $athlete['id']])) {
                $dojos[$id]['already']++;
                $already++;
                continue;
            }
            if ($quotes[$code] === null) {
                $skipped++;
                continue;
            }

            $dojos[$id][$class]++;
            $dojos[$id]['athletes'][] = ['name' => $athlete['full_name'], 'class' => $class, 'amount' => $quotes[$code]['total']];
            $cents = (int) round($quotes[$code]['total'] * 100);
            $dojos[$id]['new_total'] = ($dojos[$id]['new_total'] * 100 + $cents) / 100;
            $newCents += $cents;
            $newCount++;
        }

        return [
            'year'             => $year,
            'quotes'           => $quotes,
            'dojos'            => array_values(array_filter($dojos, fn ($d) => $d['black'] + $d['brown'] + $d['already'] > 0)),
            'new_count'        => $newCount,
            'new_total'        => $newCents / 100,
            'already_count'    => $already,
            'skipped_no_price' => $skipped,
        ];
    }

    /**
     * Creates the year's annual fee charges (one per active black/brown belt athlete, once per year:
     * UNIQUE(source_type, source_id) makes a second launch a no-op for those already charged).
     *
     * @return int number of charges created
     * @throws \DomainException
     */
    public function launchAnnualFees(int $year, int $adminId): int
    {
        $this->assertAvailable();
        $this->assertYear($year);

        $quotes = $this->annualQuotes();
        if ($quotes[ChargeRules::ANNUAL_BLACK] === null && $quotes[ChargeRules::ANNUAL_BROWN] === null) {
            throw new \DomainException('Ligue as anuidades aos itens da Tabela de Custas em Configurações do Financeiro antes de lançar.');
        }

        $sourceType = $this->annualSourceType($year);
        $pdo        = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $charged = $this->finance->chargedSourceIds($sourceType);
            $created = 0;

            foreach ($this->finance->annualCandidates() as $athlete) {
                $class = BeltClass::of($athlete['belt_name'], $athlete['belt_color'], !empty($athlete['is_black_belt']));
                $code  = ChargeRules::annualCode($class);

                if ($code === null || $quotes[$code] === null || isset($charged[(int) $athlete['id']])) {
                    continue;
                }

                $this->recordCharge(
                    (int) $athlete['dojo_id'],
                    $quotes[$code],
                    sprintf('Anuidade %d – %s – %s', $year, $class === BeltClass::BLACK ? 'Faixa preta' : 'Faixa marrom', $athlete['full_name']),
                    $sourceType,
                    (int) $athlete['id'],
                    (int) $athlete['id'],
                    $adminId
                );
                $created++;
            }

            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                throw new \DomainException('As anuidades de ' . $year . ' já estavam sendo lançadas. Recarregue a página e confira.');
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        error_log(sprintf('Annual fees %d launched by user %d: %d charges', $year, $adminId, $created));

        return $created;
    }

    /** @return array<string, array|null> code => quote */
    private function annualQuotes(): array
    {
        return [
            ChargeRules::ANNUAL_BLACK => $this->quote(ChargeRules::ANNUAL_BLACK),
            ChargeRules::ANNUAL_BROWN => $this->quote(ChargeRules::ANNUAL_BROWN),
        ];
    }

    private function annualSourceType(int $year): string
    {
        return 'annual_fee_' . $year;
    }

    private function assertYear(int $year): void
    {
        $current = (int) date('Y');
        if ($year < $current - 1 || $year > $current + 1) {
            throw new \DomainException('Escolha um ano entre ' . ($current - 1) . ' e ' . ($current + 1) . '.');
        }
    }

    // ------------------------------------------------------------------ Pix

    /**
     * Pix data for the payment box; the payload carries the amount of the current selection.
     *
     * @return array{key: string, key_display: string, key_type: string, receiver: string, city: string, instructions: string, payload: string}|null
     */
    public function pix(?float $amount = null): ?array
    {
        if (!$this->available()) {
            return null;
        }

        $s = $this->finance->settings();
        if (empty($s['pix_key']) || empty($s['pix_key_type'])) {
            return null;
        }

        try {
            $payload = PixPayload::build($s['pix_key'], $s['pix_key_type'], (string) $s['pix_receiver_name'], (string) $s['pix_city'], $amount);
        } catch (\InvalidArgumentException $e) {
            error_log('FinanceService::pix invalid key in settings: ' . $e->getMessage());
            return null;
        }

        return [
            'key'          => PixPayload::normalizeKey($s['pix_key'], $s['pix_key_type']),
            'key_display'  => PixPayload::displayKey($s['pix_key'], $s['pix_key_type']),
            'key_type'     => $s['pix_key_type'],
            'receiver'     => (string) $s['pix_receiver_name'],
            'city'         => (string) $s['pix_city'],
            'instructions' => (string) ($s['payment_instructions'] ?? ''),
            'payload'      => $payload,
        ];
    }

    /**
     * Pix payload for a selection of the dojo's own pending charges (amount computed here, never
     * trusted from the browser).
     *
     * @throws \DomainException
     */
    public function pixForCharges(int $dojoId, array $chargeIds): array
    {
        $this->assertAvailable();

        $ids = array_values(array_unique(array_filter(array_map('intval', $chargeIds), fn ($id) => $id > 0)));
        if ($ids === [] || count($ids) > self::MAX_CHARGES_PER_PAYMENT) {
            throw new \DomainException('Selecione os itens que deseja pagar.');
        }

        $amounts = [];
        foreach ($this->finance->charges($dojoId, null, [ChargeStatus::PENDING], 5000) as $charge) {
            if (in_array((int) $charge['id'], $ids, true)) {
                $amounts[(int) $charge['id']] = $charge['amount'];
            }
        }

        if (count($amounts) !== count($ids)) {
            throw new \DomainException('Algum item selecionado não está mais em aberto. Recarregue a página.');
        }

        $total = ChargeRules::sum($amounts);
        $pix   = $this->pix($total);

        if ($pix === null) {
            throw new \DomainException('A chave Pix da Federação ainda não foi configurada. Fale com o Presidente.');
        }

        return $pix + ['amount' => $total, 'amount_label' => Format::money($total), 'count' => count($ids)];
    }

    // ------------------------------------------------------------------ settings

    /** @throws \DomainException */
    public function saveSettings(array $input, array $rules, int $adminId): void
    {
        $this->assertAvailable();

        $type = (string) ($input['pix_key_type'] ?? '');
        $key  = trim((string) ($input['pix_key'] ?? ''));

        if (!in_array($type, PixPayload::KEY_TYPES, true)) {
            throw new \DomainException('Escolha o tipo da chave Pix.');
        }

        try {
            $key = PixPayload::normalizeKey($key, $type);
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('Chave Pix inválida para o tipo escolhido.');
        }

        $receiver = trim((string) ($input['pix_receiver_name'] ?? ''));
        $city     = trim((string) ($input['pix_city'] ?? ''));
        if ($receiver === '' || $city === '') {
            throw new \DomainException('Informe o nome do recebedor e a cidade (aparecem no QR Code do Pix).');
        }

        $boundRules = [];
        foreach (ChargeRules::codes() as $code => $label) {
            $itemId = (int) ($rules[$code] ?? 0);
            if ($itemId > 0 && !$this->finance->feeItemExists($itemId)) {
                throw new \DomainException('Item da Tabela de Custas inválido para "' . $label . '".');
            }
            $boundRules[$code] = $itemId > 0 ? $itemId : null;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $this->finance->saveSettings([
                'pix_key'              => $key,
                'pix_key_type'         => $type,
                'pix_receiver_name'    => mb_substr($receiver, 0, 60),
                'pix_city'             => mb_substr($city, 0, 40),
                'payment_instructions' => trim((string) ($input['payment_instructions'] ?? '')) ?: null,
            ], $adminId);

            foreach ($boundRules as $code => $itemId) {
                $this->finance->saveRule($code, $itemId, $adminId);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------------ internals

    private function review(int $paymentId, string $outcome, int $adminId, string $notes): void
    {
        $this->assertAvailable();

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $payment = $this->finance->findPayment($paymentId, true);
            if ($payment === null) {
                throw new \DomainException('Pagamento não encontrado.');
            }
            if (!PaymentStatus::isReviewable($payment['status'])) {
                throw new \DomainException('Este pagamento já foi ' . mb_strtolower(PaymentStatus::label($payment['status'])) . '.');
            }

            // Items already decided one by one stay as they are; only those still in review follow the outcome.
            $next      = PaymentStatus::chargeStatusAfter($outcome);
            $chargeIds = [];
            foreach ($this->finance->lockCharges($this->finance->chargeIdsOfPayment($paymentId)) as $charge) {
                if ($charge['status'] === ChargeStatus::IN_REVIEW) {
                    ChargeStatus::assertMove($charge['status'], $next);
                    $chargeIds[] = (int) $charge['id'];
                }
            }

            $this->finance->reviewPayment($paymentId, $outcome, $adminId, $notes !== '' ? mb_substr($notes, 0, 500) : null);
            if ($chargeIds !== []) {
                $this->finance->setChargeStatus($chargeIds, $next);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        error_log(sprintf('Payment %d %s by user %d', $paymentId, $outcome, $adminId));
    }

    private function assertAvailable(): void
    {
        if (!$this->available()) {
            throw new \DomainException('O módulo Financeiro ainda não foi instalado no banco (SQL 15_financeiro.sql).');
        }
    }
}
