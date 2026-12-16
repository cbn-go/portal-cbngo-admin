<?php

declare(strict_types=1);

namespace App\Support;

final class WebAuthnConfig
{
    public static function rpId(): string
    {
        $configured = config('webauthn.rp_id');

        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        $appUrl = (string) config('app.url', 'http://localhost');

        return (string) (parse_url($appUrl, PHP_URL_HOST) ?? 'localhost');
    }

    public static function rpName(): string
    {
        $configured = config('webauthn.rp_name');

        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        return (string) config('app.name', 'CBN-GO');
    }

    /**
     * @return list<string>
     */
    public static function allowedOrigins(): array
    {
        $origins = [];

        $appUrl = rtrim(trim((string) config('app.url', 'http://localhost')), '/');
        if ($appUrl !== '') {
            $origins[] = $appUrl;
        }

        $configured = config('webauthn.allowed_origins', []);
        if (is_array($configured)) {
            foreach ($configured as $origin) {
                if (! is_string($origin)) {
                    continue;
                }
                $normalized = rtrim(trim($origin), '/');
                if ($normalized !== '') {
                    $origins[] = $normalized;
                }
            }
        }

        return array_values(array_unique($origins));
    }

    public static function isOriginAllowed(string $origin): bool
    {
        $normalized = rtrim(trim($origin), '/');

        if ($normalized === '') {
            return false;
        }

        return in_array($normalized, self::allowedOrigins(), true);
    }
}
