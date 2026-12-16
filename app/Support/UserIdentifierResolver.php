<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

final class UserIdentifierResolver
{
    public static function resolve(string $identifier): ?User
    {
        $trimmed = trim($identifier);

        if ($trimmed === '') {
            return null;
        }

        if (str_contains($trimmed, '@')) {
            return User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($trimmed)])
                ->first();
        }

        $digits = Cpf::normalize($trimmed);

        if ($digits === null || ! Cpf::isValid($digits)) {
            return null;
        }

        return User::query()->where('cpf', $digits)->first();
    }

    public static function normalizeForRateLimit(string $identifier): string
    {
        $trimmed = trim($identifier);

        if ($trimmed === '') {
            return 'empty';
        }

        if (str_contains($trimmed, '@')) {
            return mb_strtolower($trimmed);
        }

        $digits = Cpf::normalize($trimmed);

        return $digits ?? mb_strtolower($trimmed);
    }
}
