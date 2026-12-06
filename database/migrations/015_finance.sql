-- Finance: each dojo's ledger of what it owes the federation, and the payments that settle it.
-- dojo_charges is generic (category + polymorphic source) so championship entries, annual fees etc.
-- plug in later. dojo_payments already carries gateway columns for a future Asaas/bank integration.
-- Money FKs are RESTRICT; nothing cascades. Idempotent (CREATE IF NOT EXISTS + INSERT IGNORE).

CREATE TABLE IF NOT EXISTS finance_settings (
    id TINYINT UNSIGNED NOT NULL DEFAULT 1,
    pix_key VARCHAR(100) NULL,
    pix_key_type VARCHAR(10) NULL,
    pix_receiver_name VARCHAR(60) NULL,
    pix_city VARCHAR(40) NULL,
    payment_instructions TEXT NULL,
    updated_by INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_charge_rules (
    code VARCHAR(40) NOT NULL,
    fee_item_id INT NULL,
    updated_by INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dojo_charges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    dojo_id INT NOT NULL,
    category VARCHAR(30) NOT NULL,
    charge_code VARCHAR(40) NOT NULL,
    source_type VARCHAR(30) NULL,
    source_id INT NULL,
    athlete_id INT NULL,
    description VARCHAR(255) NOT NULL,
    fee_item_id INT NULL,
    fgkirs_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    cbki_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    amount DECIMAL(10,2) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    paid_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    cancelled_by INT NULL,
    cancel_reason VARCHAR(255) NULL,
    UNIQUE KEY uq_charge_source (source_type, source_id),
    INDEX idx_dojo_status (dojo_id, status),
    INDEX idx_dojo_category (dojo_id, category, created_at),
    INDEX idx_status_paid (status, paid_at),
    CONSTRAINT fk_charges_dojo FOREIGN KEY (dojo_id) REFERENCES dojos(id) ON DELETE RESTRICT,
    CONSTRAINT fk_charges_athlete FOREIGN KEY (athlete_id) REFERENCES athletes(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dojo_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    dojo_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    method VARCHAR(20) NOT NULL DEFAULT 'pix_manual',
    status VARCHAR(20) NOT NULL DEFAULT 'submitted',
    receipt_file VARCHAR(100) NULL,
    receipt_original_name VARCHAR(255) NULL,
    notes TEXT NULL,
    submitted_by INT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    review_notes VARCHAR(500) NULL,
    gateway VARCHAR(30) NULL,
    gateway_reference VARCHAR(100) NULL,
    gateway_payload MEDIUMTEXT NULL,
    UNIQUE KEY uq_gateway_reference (gateway, gateway_reference),
    INDEX idx_dojo_submitted (dojo_id, submitted_at),
    INDEX idx_status (status),
    CONSTRAINT fk_payments_dojo FOREIGN KEY (dojo_id) REFERENCES dojos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dojo_payment_charges (
    payment_id INT NOT NULL,
    charge_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (payment_id, charge_id),
    INDEX idx_charge (charge_id),
    CONSTRAINT fk_payment_charges_payment FOREIGN KEY (payment_id) REFERENCES dojo_payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payment_charges_charge FOREIGN KEY (charge_id) REFERENCES dojo_charges(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO finance_settings (id, pix_key, pix_key_type, pix_receiver_name, pix_city, payment_instructions) VALUES
  (1, '29834577000180', 'cnpj', 'FGKIRS', 'Santa Rosa', 'Pague pelo Pix (QR Code ou copia e cola), anexe o comprovante e envie. A Federação confirma o pagamento em seguida.');

-- Fee schedule items 12 ("Certificados KYU") and 14 ("2ª via de certificados") from migration 014.
-- Black belt certificates have no item of their own yet: unbound codes fall back to "certificate".
INSERT IGNORE INTO finance_charge_rules (code, fee_item_id)
  SELECT 'certificate', id FROM fee_schedule_items WHERE id = 12;
INSERT IGNORE INTO finance_charge_rules (code, fee_item_id)
  SELECT 'certificate_copy', id FROM fee_schedule_items WHERE id = 14;
