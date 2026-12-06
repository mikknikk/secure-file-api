<?php
declare(strict_types=1);
namespace SecureFileApi;

final class Http
{
    public static function json(int $status, array $body): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function header(string $name): ?string
    {
        $normalized = strtolower($name);
        if ($normalized === 'content-type') {
            $value = $_SERVER['CONTENT_TYPE'] ?? null;
        } elseif ($normalized === 'content-length') {
            $value = $_SERVER['CONTENT_LENGTH'] ?? null;
        } else {
            $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
            $value = $_SERVER[$key] ?? null;
        }
        return is_string($value) ? $value : null;
    }
}
