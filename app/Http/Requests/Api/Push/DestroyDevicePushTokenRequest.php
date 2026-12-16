<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Push;

use Illuminate\Foundation\Http\FormRequest;

class DestroyDevicePushTokenRequest extends FormRequest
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
            'token' => ['required_without:device_key', 'nullable', 'string', 'max:4096'],
            'device_key' => ['required_without:token', 'nullable', 'string', 'max:120'],
        ];
    }

    public function token(): ?string
    {
        $token = $this->validated('token');

        return is_string($token) && $token !== '' ? $token : null;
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
