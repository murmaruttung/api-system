<?php
/**
 * API Response Helper
 * Menyediakan format response JSON yang konsisten dan aman
 */

require_once __DIR__ . '/Security.php';

class ApiResponse
{
    /**
     * Kirim response sukses
     */
    public static function success(mixed $data = null, string $message = 'Berhasil', int $code = 200, array $meta = []): void
    {
        self::send([
            'success' => true,
            'message' => $message,
            'data'    => $data,
            'meta'    => $meta ?: null,
        ], $code);
    }

    /**
     * Kirim response error
     */
    public static function error(string $message = 'Terjadi kesalahan', int $code = 400, ?array $errors = null): void
    {
        self::send([
            'success' => false,
            'message' => $message,
            'errors'  => $errors,
        ], $code);
    }

    /**
     * Response 401 Unauthorized
     */
    public static function unauthorized(string $message = 'Autentikasi diperlukan'): void
    {
        self::error($message, 401);
    }

    /**
     * Response 403 Forbidden
     */
    public static function forbidden(string $message = 'Akses ditolak'): void
    {
        self::error($message, 403);
    }

    /**
     * Response 404 Not Found
     */
    public static function notFound(string $message = 'Data tidak ditemukan'): void
    {
        self::error($message, 404);
    }

    /**
     * Response 422 Validation Error
     */
    public static function validationError(array $errors, string $message = 'Data tidak valid'): void
    {
        self::error($message, 422, $errors);
    }

    /**
     * Response 429 Too Many Requests
     */
    public static function rateLimited(string $message = 'Rate limit terlampaui'): void
    {
        self::error($message, 429);
    }

    /**
     * Response 500 Server Error
     */
    public static function serverError(string $message = 'Terjadi kesalahan internal server'): void
    {
        self::error($message, 500);
    }

    /**
     * Kirim response JSON
     */
    private static function send(array $response, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=UTF-8');

        // Security headers
        Security::setSecurityHeaders();

        // Encode JSON dengan flag keamanan
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        exit;
    }

    /**
     * Format data paginasi
     */
    public static function paginate(array $data, int $total, int $page, int $perPage): array
    {
        $totalPages = (int)ceil($total / $perPage);
        return [
            'items'      => $data,
            'pagination' => [
                'total_items'  => $total,
                'total_pages'  => $totalPages,
                'current_page' => $page,
                'per_page'     => $perPage,
                'has_next'     => $page < $totalPages,
                'has_prev'     => $page > 1,
            ],
        ];
    }
}
