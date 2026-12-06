<?php

namespace Domain\Finance;

/**
 * Which annual fee a graduation pays: black belt, brown belt or none. The is_black_belt flag is not
 * reliable in every database, so name and color are read too. Brown is a dark orange hue
 * (e.g. #804a00); bright orange (#ff7b00) must not match.
 */
final class BeltClass
{
    public const BLACK = 'black';
    public const BROWN = 'brown';

    public static function of(?string $beltName, ?string $beltColor, bool $isBlackBeltFlag = false): ?string
    {
        $name = mb_strtolower(trim((string) $beltName));

        if ($isBlackBeltFlag || str_contains($name, 'preta') || str_contains($name, 'black') || preg_match('/\bdan\b/u', $name)) {
            return self::BLACK;
        }

        if (str_contains($name, 'marrom') || str_contains($name, 'brown') || self::isBrownColor($beltColor)) {
            return self::BROWN;
        }

        return null;
    }

    private static function isBrownColor(?string $hex): bool
    {
        if (!preg_match('/^#?([0-9a-f]{6})$/i', trim((string) $hex), $m)) {
            return false;
        }

        [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split($m[1], 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l   = ($max + $min) / 2;
        $d   = $max - $min;

        if ($d < 0.0001) {
            return false;
        }

        $s = $d / (1 - abs(2 * $l - 1));
        $h = match ($max) {
            $r      => 60 * fmod((($g - $b) / $d), 6),
            $g      => 60 * ((($b - $r) / $d) + 2),
            default => 60 * ((($r - $g) / $d) + 4),
        };
        $h = $h < 0 ? $h + 360 : $h;

        return $h >= 15 && $h <= 45 && $s >= 0.6 && $l >= 0.12 && $l <= 0.35;
    }
}
