<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Push;

use App\Enums\PushPlatform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDevicePushTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:20', 'max:4096'],
            'platform' => ['required', 'string', Rule::enum(PushPlatform::class)],
            'device_key' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function platform(): PushPlatform
    {
        return PushPlatform::from((string) $this->validated('platform'));
    }

    public function token(): string
    {
        return (string) $this->validated('token');
    }

    public function deviceKey(): ?string
    {
        $key = $this->validated('device_key');

        if (! is_string($key)) {
            return null;
        }

        $trimmed = trim($key);

        return $trimmed === '' ? null : $trimmed;
    }
}
