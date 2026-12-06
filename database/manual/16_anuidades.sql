-- =====================================================================================
-- FGKIRS — Financeiro: anuidades de faixa preta e faixa marrom.
-- Liga "Anuidade Faixa Preta" (item 17) e "Anuidade Faixa Marrom" (item 18) da Tabela de
-- Custas às cobranças anuais. Não cria tabela nem lança cobrança: quem lança é o Presidente,
-- no botão "Lançar anuidades" do Financeiro. Pode rodar de novo sem erro.
-- =====================================================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO finance_charge_rules (code, fee_item_id)
  SELECT 'annual_black_belt', id FROM fee_schedule_items WHERE id = 17;
INSERT IGNORE INTO finance_charge_rules (code, fee_item_id)
  SELECT 'annual_brown_belt', id FROM fee_schedule_items WHERE id = 18;

INSERT IGNORE INTO schema_migrations (version) VALUES ('016_finance_annual_fees');

-- ---------------------------------------------------------------- conferência
SELECT code, fee_item_id FROM finance_charge_rules ORDER BY code;
-- Esperado: annual_black_belt=17, annual_brown_belt=18, certificate=12, certificate_copy=14.
