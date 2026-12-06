<?php

namespace Domain\Finance;

/**
 * Static Pix "copia e cola" (BR Code, EMV MPM) with an optional amount.
 * Spec: Manual de Padrões para Iniciação do Pix (BACEN), CRC16-CCITT-FALSE over the payload + "6304".
 */
final class PixPayload
{
    public const KEY_TYPES = ['cnpj', 'cpf', 'email', 'phone', 'random'];

    private const NAME_MAX = 25;
    private const CITY_MAX = 15;
    private const TXID_MAX = 25;

    /**
     * @throws \InvalidArgumentException when the key is invalid for its type
     */
    public static function build(
        string $key,
        string $keyType,
        string $receiverName,
        string $city,
        ?float $amount = null,
        string $txid = '***'
    ): string {
        $merchantAccount = self::field('00', 'br.gov.bcb.pix') . self::field('01', self::normalizeKey($key, $keyType));

        $txid = preg_replace('/[^A-Za-z0-9]/', '', $txid) ?: '***';

        $payload = self::field('00', '01')
            . self::field('26', $merchantAccount)
            . self::field('52', '0000')
            . self::field('53', '986')
            . ($amount !== null && $amount > 0 ? self::field('54', number_format($amount, 2, '.', '')) : '')
            . self::field('58', 'BR')
            . self::field('59', self::clean($receiverName, self::NAME_MAX) ?: 'FGKIRS')
            . self::field('60', self::clean($city, self::CITY_MAX) ?: 'BRASIL')
            . self::field('62', self::field('05', substr($txid, 0, self::TXID_MAX)))
            . '6304';

        return $payload . self::crc16($payload);
    }

    /** Key in the format the Pix directory (DICT) stores it. */
    public static function normalizeKey(string $key, string $keyType): string
    {
        $key = trim($key);

        $normalized = match ($keyType) {
            'cnpj'   => preg_replace('/\D/', '', $key),
            'cpf'    => preg_replace('/\D/', '', $key),
            'phone'  => '+' . (str_starts_with($d = preg_replace('/\D/', '', $key), '55') ? $d : '55' . $d),
            'email'  => mb_strtolower($key),
            'random' => mb_strtolower($key),
            default  => throw new \InvalidArgumentException('Tipo de chave Pix inválido.'),
        };

        $valid = match ($keyType) {
            'cnpj'   => strlen($normalized) === 14,
            'cpf'    => strlen($normalized) === 11,
            'phone'  => (bool) preg_match('/^\+55\d{10,11}$/', $normalized),
            'email'  => filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false && strlen($normalized) <= 77,
            'random' => (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $normalized),
        };

        if (!$valid) {
            throw new \InvalidArgumentException('Chave Pix inválida para o tipo informado.');
        }

        return $normalized;
    }

    /** Key formatted for display (the "copiar chave" button copies this). */
    public static function displayKey(string $key, string $keyType): string
    {
        $d = preg_replace('/\D/', '', $key);

        return match (true) {
            $keyType === 'cnpj' && strlen($d) === 14 => vsprintf('%s.%s.%s/%s-%s', [substr($d, 0, 2), substr($d, 2, 3), substr($d, 5, 3), substr($d, 8, 4), substr($d, 12)]),
            $keyType === 'cpf' && strlen($d) === 11  => vsprintf('%s.%s.%s-%s', [substr($d, 0, 3), substr($d, 3, 3), substr($d, 6, 3), substr($d, 9)]),
            default                                  => trim($key),
        };
    }

    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;

        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }

    private static function field(string $id, string $value): string
    {
        return $id . sprintf('%02d', strlen($value)) . $value;
    }

    /** Name and city: ASCII uppercase, no accents, within the EMV length limit. */
    private static function clean(string $value, int $max): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $ascii = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', (string) $ascii));

        return trim(substr(preg_replace('/\s+/', ' ', $ascii), 0, $max));
    }
}
