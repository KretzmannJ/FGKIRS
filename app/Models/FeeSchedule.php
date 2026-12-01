<?php

namespace Models;

use Core\Database;
use Helpers\Format;
use PDO;

class FeeSchedule
{
    /** Whether the migration has been applied (pages degrade instead of breaking). */
    public static function isAvailable(): bool
    {
        try {
            Database::getInstance()->query("SELECT 1 FROM fee_schedule_items LIMIT 1");
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @return array{settings: array, sections: array}
     */
    public static function get(): array
    {
        $empty = ['settings' => [], 'sections' => []];

        try {
            $db = Database::getInstance();

            $settings = $db->query("SELECT * FROM fee_schedule_settings WHERE id = 1 LIMIT 1")
                ->fetch(PDO::FETCH_ASSOC) ?: [];

            $sections = $db->query("SELECT * FROM fee_schedule_sections ORDER BY sort_order, id")
                ->fetchAll(PDO::FETCH_ASSOC);

            $items = $db->query("SELECT * FROM fee_schedule_items ORDER BY sort_order, id")
                ->fetchAll(PDO::FETCH_ASSOC);

            $bySection = [];
            foreach ($items as $item) {
                $bySection[$item['section_id']][] = $item;
            }

            foreach ($sections as &$section) {
                $section['items'] = $bySection[$section['id']] ?? [];
            }
            unset($section);

            return ['settings' => $settings, 'sections' => $sections];
        } catch (\Throwable $e) {
            error_log('FeeSchedule::get error: ' . $e->getMessage());
            return $empty;
        }
    }

    /** Sum of the amounts that exist; null when the row has neither. */
    public static function total(array $item): ?float
    {
        $parts = array_filter(
            [$item['fgkirs_amount'], $item['cbki_amount']],
            fn ($v) => $v !== null && $v !== ''
        );

        return $parts === [] ? null : (float) array_sum($parts);
    }

    /** Paragraphs from a newline-separated text block. */
    public static function paragraphs(?string $text): array
    {
        $lines = preg_split('/\R/', (string) $text) ?: [];

        return array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));
    }

    /**
     * Replaces the whole schedule with the submitted state in one transaction.
     * Rows missing from the payload are deleted; rows with an id are updated; the rest are inserted.
     *
     * @param array $settings  reference_period, highlight_*, general_notes
     * @param array $sections  list of [id, title, show_total, notes, items => list of [id, label, fgkirs, cbki]]
     */
    public static function save(array $settings, array $sections, int $userId): void
    {
        $db  = Database::getInstance();
        $pdo = $db->getConnection();
        $pdo->beginTransaction();

        try {
            $db->query(
                "INSERT INTO fee_schedule_settings
                    (id, reference_period, highlight_title, highlight_amount, highlight_note, general_notes, updated_by)
                 VALUES (1, :period, :title, :amount, :note, :notes, :user)
                 ON DUPLICATE KEY UPDATE
                    reference_period = VALUES(reference_period),
                    highlight_title  = VALUES(highlight_title),
                    highlight_amount = VALUES(highlight_amount),
                    highlight_note   = VALUES(highlight_note),
                    general_notes    = VALUES(general_notes),
                    updated_by       = VALUES(updated_by)",
                [
                    'period' => $settings['reference_period'],
                    'title'  => $settings['highlight_title'],
                    'amount' => $settings['highlight_amount'],
                    'note'   => $settings['highlight_note'],
                    'notes'  => $settings['general_notes'],
                    'user'   => $userId,
                ]
            );

            $keepSections = [];
            $keepItems    = [];

            foreach (array_values($sections) as $sIdx => $section) {
                $params = [
                    'title' => $section['title'],
                    'total' => $section['show_total'] ? 1 : 0,
                    'notes' => $section['notes'],
                    'sort'  => $sIdx + 1,
                ];

                if ($section['id'] > 0) {
                    $db->query(
                        "UPDATE fee_schedule_sections
                            SET title = :title, show_total = :total, notes = :notes, sort_order = :sort
                          WHERE id = :id",
                        $params + ['id' => $section['id']]
                    );
                    $sectionId = $section['id'];
                } else {
                    $db->query(
                        "INSERT INTO fee_schedule_sections (title, show_total, notes, sort_order)
                         VALUES (:title, :total, :notes, :sort)",
                        $params
                    );
                    $sectionId = (int) $pdo->lastInsertId();
                }
                $keepSections[] = $sectionId;

                foreach (array_values($section['items']) as $iIdx => $item) {
                    $itemParams = [
                        'label' => $item['label'],
                        'fg'    => $item['fgkirs'],
                        'cb'    => $item['cbki'],
                        'sort'  => $iIdx + 1,
                    ];

                    if ($item['id'] > 0) {
                        $db->query(
                            "UPDATE fee_schedule_items
                                SET section_id = :section, label = :label, fgkirs_amount = :fg,
                                    cbki_amount = :cb, sort_order = :sort
                              WHERE id = :id",
                            $itemParams + ['section' => $sectionId, 'id' => $item['id']]
                        );
                        $keepItems[] = $item['id'];
                    } else {
                        $db->query(
                            "INSERT INTO fee_schedule_items (section_id, label, fgkirs_amount, cbki_amount, sort_order)
                             VALUES (:section, :label, :fg, :cb, :sort)",
                            $itemParams + ['section' => $sectionId]
                        );
                        $keepItems[] = (int) $pdo->lastInsertId();
                    }
                }
            }

            // Items first: the section FK is RESTRICT
            self::deleteExcept($pdo, 'fee_schedule_items', $keepItems);
            self::deleteExcept($pdo, 'fee_schedule_sections', $keepSections);

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function deleteExcept(PDO $pdo, string $table, array $keepIds): void
    {
        if ($keepIds === []) {
            $pdo->exec("DELETE FROM {$table}");
            return;
        }

        $marks = implode(',', array_fill(0, count($keepIds), '?'));
        $pdo->prepare("DELETE FROM {$table} WHERE id NOT IN ({$marks})")->execute(array_map('intval', $keepIds));
    }

    public static function formatAmount(?string $value): string
    {
        return $value === null || $value === '' ? '' : number_format((float) $value, 2, ',', '.');
    }
}
