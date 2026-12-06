<?php

namespace Helpers;

/**
 * Payment receipts (bank data): kept outside public/ under storage/receipts, with random names,
 * and served only through FinanceController::receipt after the dojo scope check.
 */
class PaymentReceipt
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    private const EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
    ];

    public static function directory(): string
    {
        return dirname(__DIR__, 2) . '/storage/receipts';
    }

    public static function hasUpload(?array $file): bool
    {
        return $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /** Error message for the user, or null when the file is acceptable. */
    public static function validate(?array $file): ?string
    {
        if (!self::hasUpload($file)) {
            return 'Anexe o comprovante do pagamento (PDF, JPG, PNG ou WebP).';
        }

        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > self::MAX_BYTES) {
            return 'O comprovante deve ter no máximo 5 MB.';
        }

        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return 'Não foi possível receber o comprovante. Tente novamente.';
        }

        if (self::mime($file['tmp_name']) === null) {
            return 'O comprovante precisa ser um arquivo PDF, JPG, PNG ou WebP.';
        }

        return null;
    }

    /**
     * Moves the upload into storage. Returns the stored file name.
     *
     * @throws \RuntimeException when the file cannot be written
     */
    public static function store(array $file): string
    {
        $dir = self::directory();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Receipt directory cannot be created: ' . $dir);
        }

        $ext  = self::EXTENSIONS[self::mime($file['tmp_name'])] ?? 'bin';
        $name = date('Ym') . '-' . bin2hex(random_bytes(16)) . '.' . $ext;

        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new \RuntimeException('Receipt upload could not be moved.');
        }

        return $name;
    }

    public static function path(string $name): ?string
    {
        $path = self::directory() . '/' . basename($name);

        return is_file($path) ? $path : null;
    }

    public static function contentType(string $name): string
    {
        return array_search(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true) ?: 'application/octet-stream';
    }

    public static function delete(?string $name): void
    {
        if ($name && ($path = self::path($name))) {
            @unlink($path);
        }
    }

    /** Detected (not declared) MIME type when it is one of the accepted ones. */
    private static function mime(string $tmp): ?string
    {
        $mime = class_exists(\finfo::class)
            ? (new \finfo(FILEINFO_MIME_TYPE))->file($tmp)
            : (function_exists('mime_content_type') ? mime_content_type($tmp) : false);

        return is_string($mime) && isset(self::EXTENSIONS[$mime]) ? $mime : null;
    }
}
