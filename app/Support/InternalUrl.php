<?php

namespace App\Support;

/** Validasi tautan internal aplikasi (path absolut, tanpa skema/host) untuk mencegah open redirect. */
final class InternalUrl
{
    public const FALLBACK = '/notifikasi';

    public static function isValid(?string $url): bool
    {
        if ($url === null) {
            return false;
        }

        $url = trim($url);

        if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//')) {
            return false;
        }

        if (str_contains($url, '\\') || str_contains($url, "\0")) {
            return false;
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) === 1) {
            return false;
        }

        $parts = parse_url($url);

        return $parts !== false
            && ! isset($parts['scheme'])
            && ! isset($parts['host'])
            && ! isset($parts['user']);
    }

    public static function safe(?string $url, ?string $fallback = null): string
    {
        return self::isValid($url) ? trim((string) $url) : ($fallback ?? self::FALLBACK);
    }
}
