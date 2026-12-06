<?php

namespace Services;

use Core\Database;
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

            $chargeIds = $this->finance->chargeIdsOfPayment($paymentId);
            $next      = PaymentStatus::chargeStatusAfter($outcome);

            foreach ($this->finance->lockCharges($chargeIds) as $charge) {
                ChargeStatus::assertMove($charge['status'], $next);
            }

            $this->finance->reviewPayment($paymentId, $outcome, $adminId, $notes !== '' ? mb_substr($notes, 0, 500) : null);
            $this->finance->setChargeStatus($chargeIds, $next);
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
