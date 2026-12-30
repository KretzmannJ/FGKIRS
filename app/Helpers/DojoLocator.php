<?php

namespace Helpers;

/** Resolves a dojo's free-text city to the coordinates of the municipality seat (RS and SC). */
class DojoLocator
{
    private static ?array $cities = null;

    /** @return array{0: float, 1: float}|null */
    public static function locate(?string $city, ?string $state): ?array
    {
        $city  = trim((string) $city);
        $state = strtoupper(trim((string) $state)) ?: 'RS';

        // A UF typed inside the city name wins over the state column ("Águas de Chapecó SC")
        if (preg_match('/^(.*?)[\s\-–\/,]+(RS|SC)$/iu', $city, $m)) {
            $city  = $m[1];
            $state = strtoupper($m[2]);
        }

        self::$cities ??= json_decode(file_get_contents(__DIR__ . '/../Data/municipalities_south.json'), true);

        return self::$cities[$state][self::normalize($city)] ?? null;
    }

    private static function normalize(string $name): string
    {
        $name = strtr(mb_strtolower($name, 'UTF-8'), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', '-' => ' ', "'" => '', '’' => '',
        ]);

        return trim(preg_replace('/\s+/', ' ', $name));
    }
}
