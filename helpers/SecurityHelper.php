<?php

class SecurityHelper
{
    public static function sanitizeString(string $value): string
    {
        return trim(strip_tags($value));
    }

    public static function sanitizeArray(array $data): array
    {
        return array_map(static fn($value) => is_string($value) ? self::sanitizeString($value) : $value, $data);
    }

    public static function generateCsrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public static function validateCsrfToken(string $token): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        return !empty($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
    }

    public static function getUserIp(): string
    {
        foreach (['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
            if (!empty($_SERVER[$key])) {
                return explode(',', $_SERVER[$key])[0];
            }
        }

        return '127.0.0.1';
    }
}
