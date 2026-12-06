<?php

namespace Domain\Finance;

/**
 * What a dojo owes the federation, grouped as tabs in the Finance screen.
 * Adding a new kind of debt (championship entries, annual fees...) = one entry here
 * plus a call to FinanceService::recordCharge() where the debt is born.
 */
final class ChargeCategory
{
    public const CERTIFICATE  = 'certificate';
    public const CHAMPIONSHIP = 'championship';
    public const ANNUAL_FEE   = 'annual_fee';
    public const AFFILIATION  = 'affiliation';
    public const OTHER        = 'other';

    /** Enabled categories always show their tab; disabled ones only when they already hold charges. */
    private const ALL = [
        self::CERTIFICATE  => ['label' => 'Exames e certificados', 'enabled' => true],
        self::CHAMPIONSHIP => ['label' => 'Inscrições em eventos', 'enabled' => false],
        self::ANNUAL_FEE   => ['label' => 'Anuidades e alvará', 'enabled' => false],
        self::AFFILIATION  => ['label' => 'Filiação e registro', 'enabled' => false],
        self::OTHER        => ['label' => 'Outros', 'enabled' => false],
    ];

    public static function exists(string $key): bool
    {
        return isset(self::ALL[$key]);
    }

    public static function label(string $key): string
    {
        return self::ALL[$key]['label'] ?? 'Outros';
    }

    /**
     * Tabs in display order.
     *
     * @param string[] $withCharges categories that already have rows for the current dojo/filter
     * @return array<string, string> key => label
     */
    public static function tabs(array $withCharges = []): array
    {
        $tabs = [];

        foreach (self::ALL as $key => $meta) {
            if ($meta['enabled'] || in_array($key, $withCharges, true)) {
                $tabs[$key] = $meta['label'];
            }
        }

        return $tabs;
    }

    /** @return array<string, string> every category, for reports */
    public static function all(): array
    {
        return array_map(fn (array $meta) => $meta['label'], self::ALL);
    }
}
