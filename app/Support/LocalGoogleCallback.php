<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Pilih callback lokal dari dua asal yang dikonfigurasi, bukan Host bebas. */
final class LocalGoogleCallback
{
    public static function resolve(Request $request, string $appUrl, string $loopbackUrl): ?string
    {
        $public = self::parts($appUrl);
        $loopback = self::parts($loopbackUrl);
        if (! $public || ! $loopback
            || strtolower($public['scheme']) !== 'https'
            || ! in_array($public['path'] ?? '', ['', '/'], true)
            || in_array(strtolower($public['host']), ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || strtolower($loopback['scheme']) !== 'http'
            || ! in_array(strtolower($loopback['host']), ['localhost', '127.0.0.1'], true)
            || ($loopback['path'] ?? '') !== '/auth/google/callback') {
            return null;
        }

        // getHttpHost menyertakan port non-standar. Jangan membangun URL dari
        // header Host: hanya dua callback statis yang sudah dikonfigurasi.
        $host = strtolower($request->getHttpHost());
        if ($host === self::authority($public)) {
            return rtrim($appUrl, '/').'/auth/google/callback';
        }
        if ($host === self::authority($loopback)) {
            return $loopbackUrl;
        }

        return null;
    }

    private static function parts(string $url): ?array
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) return null;
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) return null;

        return $parts;
    }

    private static function authority(array $parts): string
    {
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        $default = strtolower($parts['scheme']) === 'https' ? 443 : 80;

        return $host.($port !== null && $port !== $default ? ':'.$port : '');
    }
}
