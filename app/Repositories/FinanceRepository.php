<?php

namespace Repositories;

use Core\Database;
use PDO;

/** SQL of the dojo ledger. Rules, permissions and transactions live in Services\FinanceService. */
class FinanceRepository
{
    /**
     * Probes through the raw PDO on purpose: Database::query() reacts to a missing table by running
     * the legacy auto-migrations, and the Finance screens must just warn until the SQL is applied.
     */
    public function tablesExist(): bool
    {
        try {
            Database::getInstance()->getConnection()->query("SELECT 1 FROM dojo_payment_charges LIMIT 1");
            Database::getInstance()->getConnection()->query("SELECT 1 FROM finance_charge_rules LIMIT 1");
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ------------------------------------------------------------------ settings and rules

    public function settings(): array
    {
        return Database::getInstance()->query("SELECT * FROM finance_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function saveSettings(array $data, int $userId): void
    {
        Database::getInstance()->query(
            "INSERT INTO finance_settings (id, pix_key, pix_key_type, pix_receiver_name, pix_city, payment_instructions, updated_by)
             VALUES (1, :pix_key, :pix_key_type, :pix_receiver_name, :pix_city, :payment_instructions, :updated_by)
             ON DUPLICATE KEY UPDATE
                pix_key = VALUES(pix_key),
                pix_key_type = VALUES(pix_key_type),
                pix_receiver_name = VALUES(pix_receiver_name),
                pix_city = VALUES(pix_city),
                payment_instructions = VALUES(payment_instructions),
                updated_by = VALUES(updated_by)",
            $data + ['updated_by' => $userId]
        );
    }

    /** @return array<string, int|null> code => fee item id */
    public function rules(): array
    {
        $rows = Database::getInstance()->query("SELECT code, fee_item_id FROM finance_charge_rules")->fetchAll(PDO::FETCH_ASSOC);

        return array_column(
            array_map(fn ($r) => ['code' => $r['code'], 'id' => $r['fee_item_id'] !== null ? (int) $r['fee_item_id'] : null], $rows),
            'id',
            'code'
        );
    }

    public function saveRule(string $code, ?int $feeItemId, int $userId): void
    {
        Database::getInstance()->query(
            "INSERT INTO finance_charge_rules (code, fee_item_id, updated_by) VALUES (:code, :item, :user)
             ON DUPLICATE KEY UPDATE fee_item_id = VALUES(fee_item_id), updated_by = VALUES(updated_by)",
            ['code' => $code, 'item' => $feeItemId, 'user' => $userId]
        );
    }

    /**
     * Fee items bound to a rule. A rule pointing to an item deleted from the fee schedule
     * comes back unbound (the JOIN drops it), so the fallback chain applies.
     *
     * @return array<string, array> code => item
     */
    public function boundItems(): array
    {
        $rows = Database::getInstance()->query(
            "SELECT r.code, i.id, i.label, i.fgkirs_amount, i.cbki_amount
             FROM finance_charge_rules r
             JOIN fee_schedule_items i ON i.id = r.fee_item_id"
        )->fetchAll(PDO::FETCH_ASSOC);

        $bound = [];
        foreach ($rows as $row) {
            $bound[$row['code']] = $row;
        }

        return $bound;
    }

    public function feeItems(): array
    {
        return Database::getInstance()->query(
            "SELECT i.id, i.label, i.fgkirs_amount, i.cbki_amount, s.title AS section_title
             FROM fee_schedule_items i
             JOIN fee_schedule_sections s ON s.id = i.section_id
             ORDER BY s.sort_order, s.id, i.sort_order, i.id"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function feeItemExists(int $id): bool
    {
        return (bool) Database::getInstance()->query("SELECT 1 FROM fee_schedule_items WHERE id = :id", ['id' => $id])->fetchColumn();
    }

    // ------------------------------------------------------------------ charges

    public function insertCharge(array $data): int
    {
        $db = Database::getInstance();

        $db->query(
            "INSERT INTO dojo_charges
                (dojo_id, category, charge_code, source_type, source_id, athlete_id, description, fee_item_id,
                 fgkirs_amount, cbki_amount, amount, status, created_by, cancelled_at, cancelled_by, cancel_reason)
             VALUES
                (:dojo_id, :category, :charge_code, :source_type, :source_id, :athlete_id, :description, :fee_item_id,
                 :fgkirs_amount, :cbki_amount, :amount, :status, :created_by, :cancelled_at, :cancelled_by, :cancel_reason)",
            $data
        );

        return (int) $db->lastInsertId();
    }

    public function findCharge(int $id): ?array
    {
        $row = Database::getInstance()->query("SELECT * FROM dojo_charges WHERE id = :id", ['id' => $id])->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function chargeBySource(string $sourceType, int $sourceId, bool $lock = false): ?array
    {
        $row = Database::getInstance()->query(
            "SELECT * FROM dojo_charges WHERE source_type = :type AND source_id = :id" . ($lock ? " FOR UPDATE" : ""),
            ['type' => $sourceType, 'id' => $sourceId]
        )->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Ledger rows of one dojo (or every dojo when null), newest first.
     *
     * @param string[] $statuses empty = all
     */
    public function charges(?int $dojoId, ?string $category, array $statuses, int $limit = 500): array
    {
        $where  = ['1 = 1'];
        $params = [];

        if ($dojoId !== null) {
            $where[] = 'c.dojo_id = :dojo';
            $params['dojo'] = $dojoId;
        }
        if ($category !== null) {
            $where[] = 'c.category = :category';
            $params['category'] = $category;
        }
        if ($statuses !== []) {
            $where[] = 'c.status IN (' . $this->placeholders('s', $statuses, $params) . ')';
        }

        return Database::getInstance()->query(
            "SELECT c.*, a.full_name AS athlete_name, d.name AS dojo_name,
                    IF(c.source_type = 'athlete_certificate', cert.id, NULL) AS certificate_id,
                    (SELECT MAX(pc.payment_id) FROM dojo_payment_charges pc WHERE pc.charge_id = c.id) AS last_payment_id
             FROM dojo_charges c
             JOIN dojos d ON d.id = c.dojo_id
             LEFT JOIN athletes a ON a.id = c.athlete_id
             LEFT JOIN athlete_certificates cert ON c.source_type = 'athlete_certificate' AND cert.id = c.source_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY c.created_at DESC, c.id DESC
             LIMIT " . max(1, $limit),
            $params
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return string[] categories that hold at least one charge for the dojo (null = any dojo) */
    public function categoriesInUse(?int $dojoId): array
    {
        return $dojoId === null
            ? Database::getInstance()->query("SELECT DISTINCT category FROM dojo_charges")->fetchAll(PDO::FETCH_COLUMN)
            : Database::getInstance()->query("SELECT DISTINCT category FROM dojo_charges WHERE dojo_id = :d", ['d' => $dojoId])->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return array<string, array{count: int, total: float}> status => totals */
    public function totalsByStatus(?int $dojoId, ?string $category = null): array
    {
        $where  = ['1 = 1'];
        $params = [];
        if ($dojoId !== null) {
            $where[] = 'dojo_id = :dojo';
            $params['dojo'] = $dojoId;
        }
        if ($category !== null) {
            $where[] = 'category = :category';
            $params['category'] = $category;
        }

        $rows = Database::getInstance()->query(
            "SELECT status, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total
             FROM dojo_charges WHERE " . implode(' AND ', $where) . " GROUP BY status",
            $params
        )->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $row) {
            $out[$row['status']] = ['count' => (int) $row['n'], 'total' => (float) $row['total']];
        }

        return $out;
    }

    /** Rows locked for the duration of the caller's transaction. */
    public function lockCharges(array $ids): array
    {
        $params = [];
        $in     = $this->placeholders('c', $ids, $params);

        return Database::getInstance()->query(
            "SELECT * FROM dojo_charges WHERE id IN ($in) ORDER BY id FOR UPDATE",
            $params
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function setChargeStatus(array $ids, string $status): void
    {
        $params = ['status' => $status];
        $in     = $this->placeholders('c', $ids, $params);

        Database::getInstance()->query(
            "UPDATE dojo_charges
             SET status = :status,
                 paid_at = IF(:status2 = 'paid', NOW(), NULL)
             WHERE id IN ($in)",
            $params + ['status2' => $status]
        );
    }

    public function cancelCharge(int $id, ?int $userId, string $reason): void
    {
        Database::getInstance()->query(
            "UPDATE dojo_charges SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = :user, cancel_reason = :reason
             WHERE id = :id",
            ['id' => $id, 'user' => $userId, 'reason' => mb_substr($reason, 0, 255)]
        );
    }

    // ------------------------------------------------------------------ payments

    public function insertPayment(array $data): int
    {
        $db = Database::getInstance();

        $db->query(
            "INSERT INTO dojo_payments (dojo_id, amount, method, status, receipt_file, receipt_original_name, notes, submitted_by)
             VALUES (:dojo_id, :amount, :method, :status, :receipt_file, :receipt_original_name, :notes, :submitted_by)",
            $data
        );

        return (int) $db->lastInsertId();
    }

    public function linkCharge(int $paymentId, int $chargeId, string $amount): void
    {
        Database::getInstance()->query(
            "INSERT INTO dojo_payment_charges (payment_id, charge_id, amount) VALUES (:p, :c, :a)",
            ['p' => $paymentId, 'c' => $chargeId, 'a' => $amount]
        );
    }

    public function findPayment(int $id, bool $lock = false): ?array
    {
        $row = Database::getInstance()->query(
            $lock
                ? "SELECT * FROM dojo_payments WHERE id = :id FOR UPDATE"
                : "SELECT p.*, d.name AS dojo_name, us.name AS submitted_by_name, ur.name AS reviewed_by_name
                   FROM dojo_payments p
                   JOIN dojos d ON d.id = p.dojo_id
                   LEFT JOIN users us ON us.id = p.submitted_by
                   LEFT JOIN users ur ON ur.id = p.reviewed_by
                   WHERE p.id = :id",
            ['id' => $id]
        )->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function paymentCharges(int $paymentId): array
    {
        return Database::getInstance()->query(
            "SELECT c.*, pc.amount AS paid_amount, a.full_name AS athlete_name,
                    IF(c.source_type = 'athlete_certificate', cert.id, NULL) AS certificate_id
             FROM dojo_payment_charges pc
             JOIN dojo_charges c ON c.id = pc.charge_id
             LEFT JOIN athletes a ON a.id = c.athlete_id
             LEFT JOIN athlete_certificates cert ON c.source_type = 'athlete_certificate' AND cert.id = c.source_id
             WHERE pc.payment_id = :id
             ORDER BY c.created_at, c.id",
            ['id' => $paymentId]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function chargeIdsOfPayment(int $paymentId): array
    {
        return array_map('intval', Database::getInstance()->query(
            "SELECT charge_id FROM dojo_payment_charges WHERE payment_id = :id",
            ['id' => $paymentId]
        )->fetchAll(PDO::FETCH_COLUMN));
    }

    public function reviewPayment(int $id, string $status, int $userId, ?string $notes): void
    {
        Database::getInstance()->query(
            "UPDATE dojo_payments SET status = :status, reviewed_by = :user, reviewed_at = NOW(), review_notes = :notes WHERE id = :id",
            ['id' => $id, 'status' => $status, 'user' => $userId, 'notes' => $notes]
        );
    }

    /** Appends a line to the review notes the dojo sees (column holds 500 chars). */
    public function appendPaymentNote(int $id, string $line): void
    {
        Database::getInstance()->query(
            "UPDATE dojo_payments SET review_notes = LEFT(CONCAT_WS('\n', review_notes, :line), 500) WHERE id = :id",
            ['id' => $id, 'line' => $line]
        );
    }

    /** Closes a payment whose items were all decided one by one (keeps the accumulated notes). */
    public function closePayment(int $id, string $status, int $userId): void
    {
        Database::getInstance()->query(
            "UPDATE dojo_payments SET status = :status, reviewed_by = :user, reviewed_at = NOW() WHERE id = :id",
            ['id' => $id, 'status' => $status, 'user' => $userId]
        );
    }

    /** @param string[] $statuses empty = all */
    public function payments(?int $dojoId, array $statuses = [], int $limit = 200): array
    {
        $where  = ['1 = 1'];
        $params = [];
        if ($dojoId !== null) {
            $where[] = 'p.dojo_id = :dojo';
            $params['dojo'] = $dojoId;
        }
        if ($statuses !== []) {
            $where[] = 'p.status IN (' . $this->placeholders('s', $statuses, $params) . ')';
        }

        return Database::getInstance()->query(
            "SELECT p.*, d.name AS dojo_name, u.name AS submitted_by_name,
                    (SELECT COUNT(*) FROM dojo_payment_charges pc WHERE pc.payment_id = p.id) AS charges_count
             FROM dojo_payments p
             JOIN dojos d ON d.id = p.dojo_id
             LEFT JOIN users u ON u.id = p.submitted_by
             WHERE " . implode(' AND ', $where) . "
             ORDER BY p.submitted_at DESC, p.id DESC
             LIMIT " . max(1, $limit),
            $params
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // ------------------------------------------------------------------ president's reports

    /** Every dojo with charges: amounts per status, plus the open amount per category. */
    public function dojoBalances(): array
    {
        $rows = Database::getInstance()->query(
            "SELECT d.id AS dojo_id, d.name AS dojo_name, c.category, c.status, COUNT(*) AS n, SUM(c.amount) AS total
             FROM dojo_charges c
             JOIN dojos d ON d.id = c.dojo_id
             WHERE c.status <> 'cancelled'
             GROUP BY d.id, d.name, c.category, c.status
             ORDER BY d.name"
        )->fetchAll(PDO::FETCH_ASSOC);

        $dojos = [];
        foreach ($rows as $row) {
            $id = (int) $row['dojo_id'];
            $dojos[$id] ??= ['dojo_id' => $id, 'dojo_name' => $row['dojo_name'], 'pending' => 0.0, 'in_review' => 0.0, 'paid' => 0.0, 'open_count' => 0, 'open_by_category' => []];

            $total = (float) $row['total'];
            $dojos[$id][$row['status']] = round(($dojos[$id][$row['status']] ?? 0) + $total, 2);

            if (in_array($row['status'], ['pending', 'in_review'], true)) {
                $dojos[$id]['open_count'] += (int) $row['n'];
                $dojos[$id]['open_by_category'][$row['category']] = round(($dojos[$id]['open_by_category'][$row['category']] ?? 0) + $total, 2);
            }
        }

        return array_values($dojos);
    }

    /**
     * Paid charges in a period (by the date the payment was confirmed), per category, with the
     * FGKIRS/CBKI split.
     */
    public function paidByCategory(string $from, string $to): array
    {
        return Database::getInstance()->query(
            "SELECT category, COUNT(*) AS n, SUM(fgkirs_amount) AS fgkirs, SUM(cbki_amount) AS cbki, SUM(amount) AS total
             FROM dojo_charges
             WHERE status = 'paid' AND paid_at >= :from AND paid_at < :to
             GROUP BY category
             ORDER BY total DESC",
            ['from' => $from, 'to' => $to]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Paid charges with a CBKI share in a period (by payment date), per dojo and category.
     * Basis for the repass to the confederation.
     */
    public function cbkiShare(string $from, string $to): array
    {
        return Database::getInstance()->query(
            "SELECT d.id AS dojo_id, d.name AS dojo_name, c.category, COUNT(*) AS n,
                    SUM(c.fgkirs_amount) AS fgkirs, SUM(c.cbki_amount) AS cbki, SUM(c.amount) AS total
             FROM dojo_charges c
             JOIN dojos d ON d.id = c.dojo_id
             WHERE c.status = 'paid' AND c.cbki_amount > 0 AND c.paid_at >= :from AND c.paid_at < :to
             GROUP BY d.id, d.name, c.category
             ORDER BY d.name, c.category",
            ['from' => $from, 'to' => $to]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Active athletes of the dojos (guests belong to other clubs and do not pay the dojo's annual fee). */
    public function annualCandidates(): array
    {
        return Database::getInstance()->query(
            "SELECT a.id, a.full_name, a.dojo_id, d.name AS dojo_name, g.belt_name, g.belt_color, g.is_black_belt
             FROM athletes a
             JOIN dojos d ON d.id = a.dojo_id
             JOIN graduations g ON g.id = a.graduation_id
             WHERE a.status = 'active' AND a.is_guest = 0
             ORDER BY d.name, a.full_name"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<int, true> source ids (athlete ids) already charged for a source type */
    public function chargedSourceIds(string $sourceType): array
    {
        $ids = Database::getInstance()->query(
            "SELECT source_id FROM dojo_charges WHERE source_type = :t",
            ['t' => $sourceType]
        )->fetchAll(PDO::FETCH_COLUMN);

        return array_fill_keys(array_map('intval', $ids), true);
    }

    public function dojoName(int $id): ?string
    {
        $name = Database::getInstance()->query("SELECT name FROM dojos WHERE id = :id", ['id' => $id])->fetchColumn();

        return $name === false ? null : (string) $name;
    }

    public function dojosWithCharges(): array
    {
        return Database::getInstance()->query(
            "SELECT DISTINCT d.id, d.name FROM dojos d JOIN dojo_charges c ON c.dojo_id = d.id ORDER BY d.name"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Builds ":p0, :p1..." and fills $params (native prepares do not accept arrays nor repeated names). */
    private function placeholders(string $prefix, array $values, array &$params): string
    {
        $names = [];
        foreach (array_values($values) as $i => $value) {
            $params[$prefix . $i] = $value;
            $names[] = ':' . $prefix . $i;
        }

        return implode(', ', $names);
    }
}
