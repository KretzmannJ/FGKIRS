<?php

namespace Domain\Finance;

/**
 * Which fee schedule item prices each automatic charge. The president binds codes to items in
 * Finance → Settings (finance_charge_rules), so a new price year never needs code changes.
 */
final class ChargeRules
{
    public const CERTIFICATE      = 'certificate';
    public const CERTIFICATE_COPY = 'certificate_copy';
    public const ANNUAL_BLACK     = 'annual_black_belt';
    public const ANNUAL_BROWN     = 'annual_brown_belt';

    /** code => [label, category, fallback code when unbound] */
    private const CODES = [
        self::CERTIFICATE      => ['Certificado de graduação (exame)', ChargeCategory::CERTIFICATE, null],
        self::CERTIFICATE_COPY => ['2ª via de certificado (mesma graduação)', ChargeCategory::CERTIFICATE, self::CERTIFICATE],
        self::ANNUAL_BLACK     => ['Anuidade de faixa preta (afiliação)', ChargeCategory::ANNUAL_FEE, null],
        self::ANNUAL_BROWN     => ['Anuidade de faixa marrom', ChargeCategory::ANNUAL_FEE, null],
    ];

    /** @return array<string, string> code => label */
    public static function codes(): array
    {
        return array_map(fn (array $c) => $c[0], self::CODES);
    }

    public static function exists(string $code): bool
    {
        return isset(self::CODES[$code]);
    }

    public static function label(string $code): string
    {
        return self::CODES[$code][0] ?? $code;
    }

    public static function category(string $code): string
    {
        return self::CODES[$code][1] ?? ChargeCategory::OTHER;
    }

    public static function fallback(string $code): ?string
    {
        return self::CODES[$code][2] ?? null;
    }

    /** Code for a certificate being issued: a second copy of the same graduation has its own price. */
    public static function certificateCode(bool $isCopy): string
    {
        return $isCopy ? self::CERTIFICATE_COPY : self::CERTIFICATE;
    }

    /** Annual fee code for a belt class (BeltClass::BLACK / BROWN), null when the belt pays none. */
    public static function annualCode(?string $beltClass): ?string
    {
        return match ($beltClass) {
            BeltClass::BLACK => self::ANNUAL_BLACK,
            BeltClass::BROWN => self::ANNUAL_BROWN,
            default          => null,
        };
    }

    /**
     * Walks the fallback chain until it finds a bound fee item.
     *
     * @param array<string, array|null> $bound code => fee item row (fgkirs_amount, cbki_amount, label) or null
     * @return array{code: string, item: array}|null null when nothing in the chain is bound
     */
    public static function resolve(string $code, array $bound): ?array
    {
        for ($current = $code; $current !== null; $current = self::fallback($current)) {
            if (!empty($bound[$current])) {
                return ['code' => $current, 'item' => $bound[$current]];
            }
        }

        return null;
    }

    /**
     * Amount split as stored on the charge (cents-safe). An item with neither value costs nothing.
     *
     * @return array{fgkirs: float, cbki: float, total: float}
     */
    public static function amounts(array $item): array
    {
        $fgkirs = (int) round(((float) ($item['fgkirs_amount'] ?? 0)) * 100);
        $cbki   = (int) round(((float) ($item['cbki_amount'] ?? 0)) * 100);

        return ['fgkirs' => $fgkirs / 100.0, 'cbki' => $cbki / 100.0, 'total' => ($fgkirs + $cbki) / 100.0];
    }

    /** Sum of money values without float drift. */
    public static function sum(array $values): float
    {
        return array_sum(array_map(fn ($v) => (int) round(((float) $v) * 100), $values)) / 100.0;
    }
}
