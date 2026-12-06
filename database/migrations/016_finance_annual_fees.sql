-- Annual fee (affiliation) of black and brown belts: binds the codes to fee schedule items 17
-- ("Anuidade Faixa Preta") and 18 ("Anuidade Faixa Marrom") from migration 014.
-- Idempotent: INSERT IGNORE never overwrites a binding edited later in Finance → Settings.

INSERT IGNORE INTO finance_charge_rules (code, fee_item_id)
  SELECT 'annual_black_belt', id FROM fee_schedule_items WHERE id = 17;
INSERT IGNORE INTO finance_charge_rules (code, fee_item_id)
  SELECT 'annual_brown_belt', id FROM fee_schedule_items WHERE id = 18;
