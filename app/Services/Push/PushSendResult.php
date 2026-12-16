<?php

declare(strict_types=1);

namespace App\Services\Push;

final class PushSendResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $provider,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly bool $invalidateToken = false,
    ) {}

    public static function success(string $provider): self
    {
        return new self(ok: true, provider: $provider);
    }

    public static function failure(
        string $provider,
        string $errorCode,
        string $errorMessage,
        bool $invalidateToken = false,
    ): self {
        return new self(
            ok: false,
            provider: $provider,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
            invalidateToken: $invalidateToken,
        );
    }
}
