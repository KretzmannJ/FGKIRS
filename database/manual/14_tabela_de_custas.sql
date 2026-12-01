-- =====================================================================================
-- FGKIRS — Tabela de Custas (página pública + edição só pelo Presidente).
-- Cria as 3 tabelas e carrega a tabela 2026/2027 do PDF. Pode rodar de novo sem erro
-- (os valores já editados não são sobrescritos). RODE ANTES de subir o código novo.
-- =====================================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS fee_schedule_settings (
    id TINYINT UNSIGNED NOT NULL DEFAULT 1,
    reference_period VARCHAR(30) NOT NULL,
    highlight_title VARCHAR(255) NULL,
    highlight_amount DECIMAL(10,2) NULL,
    highlight_note VARCHAR(500) NULL,
    general_notes TEXT NULL,
    updated_by INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fee_schedule_sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    show_total TINYINT(1) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    INDEX idx_sort_order (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fee_schedule_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    section_id INT NOT NULL,
    label VARCHAR(255) NOT NULL,
    fgkirs_amount DECIMAL(10,2) NULL,
    cbki_amount DECIMAL(10,2) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    INDEX idx_section_sort (section_id, sort_order),
    FOREIGN KEY (section_id) REFERENCES fee_schedule_sections(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO fee_schedule_settings (id, reference_period, highlight_title, highlight_amount, highlight_note, general_notes) VALUES
  (1, '2026/2027', 'Novos filiados até 2º DAN', 1400.00, 'Taxa de filiação com tudo incluso: diploma, carteirinha, registro e anuidade.', 'Valores válidos até 31/01/2027. Após 01/02/2027, verificar valores da CBKI.\nNegociações em até 6x, inclusa a anuidade 2027, devem ser tratadas com o Presidente da Federação até 30/11/2026.\nReparcelamento de débitos com desconto de 30% até 15/12/2026.');

INSERT IGNORE INTO fee_schedule_sections (id, title, show_total, notes, sort_order) VALUES
  (1, 'Registro e Reconhecimentos Faixas Pretas', 1, NULL, 1),
  (2, 'Competições', 0, 'Campeonatos estaduais: a sede organizadora fica com 50% das inscrições e a Federação com os outros 50%, após os pagamentos de despesas do evento (eventos obrigatórios a todos os Faixas Pretas filiados).\nCompetições regionais: totalmente por conta do organizador, e a FGKIRS apenas será apoiadora.\nOs eventos nacionais realizados pela CBKI seguem gratuitos aos filiados.', 2),
  (3, 'Certificados, Carteirinha e Transferências', 0, NULL, 3),
  (4, 'Anuidades e Alvará', 0, NULL, 4);

INSERT IGNORE INTO fee_schedule_items (id, section_id, label, fgkirs_amount, cbki_amount, sort_order) VALUES
  (1, 1, 'Faixa Preta 1º DAN', 250.00, 550.00, 1),
  (2, 1, 'Faixa Preta 2º DAN', 320.00, 680.00, 2),
  (3, 1, 'Faixa Preta 3º DAN', 380.00, 720.00, 3),
  (4, 1, 'Faixa Preta 4º DAN', 400.00, 800.00, 4),
  (5, 1, 'Faixa Preta 5º DAN', 470.00, 930.00, 5),
  (6, 1, 'Faixa Preta 6º DAN', 520.00, 1080.00, 6),
  (7, 1, 'Faixa Preta 7º DAN', 520.00, 1290.00, 7),
  (8, 2, 'Inscrições individuais e equipes — Campeonato Estadual e Copa RS', 50.00, NULL, 8),
  (9, 2, 'Inscrições individuais e equipes — copas regionais', 30.00, NULL, 9),
  (10, 2, 'Inscrições individuais e equipes (não filiados) convidadas — podendo ser alterado pelo organizador nos eventos regionais', 70.00, NULL, 10),
  (11, 2, 'Eventos nacionais', NULL, 180.00, 11),
  (12, 3, 'Certificados KYU', 50.00, NULL, 12),
  (13, 3, 'Certificados/Diplomas de cursos', 50.00, NULL, 13),
  (14, 3, '2ª via de certificados', 50.00, NULL, 14),
  (15, 3, 'Carteirinha de Filiado FGKIRS/CBKI', 60.00, NULL, 15),
  (16, 3, 'Transferência de outras entidades ou de outros Estados', 100.00, 300.00, 16),
  (17, 4, 'Anuidade Faixa Preta', 200.00, 350.00, 17),
  (18, 4, 'Anuidade Faixa Marrom', 180.00, NULL, 18),
  (19, 4, 'Alvará Academia ou Dojo', 400.00, NULL, 19);

INSERT IGNORE INTO schema_migrations (version) VALUES ('014_fee_schedule');

-- ---------------------------------------------------------------- conferência
SELECT (SELECT COUNT(*) FROM fee_schedule_settings) AS config, (SELECT COUNT(*) FROM fee_schedule_sections) AS secoes, (SELECT COUNT(*) FROM fee_schedule_items) AS itens;
-- Esperado: config=1, secoes=4, itens=18.
