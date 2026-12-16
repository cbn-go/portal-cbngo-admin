<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'identifier' => ['required_without:email', 'nullable', 'string', 'max:255'],
            'email' => ['required_without:identifier', 'nullable', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function resolvedIdentifier(): string
    {
        $identifier = trim((string) $this->input('identifier', ''));

        if ($identifier !== '') {
            return $identifier;
        }

        return trim((string) $this->input('email', ''));
    }

    public function identifierField(): string
    {
        return $this->filled('identifier') ? 'identifier' : 'email';
    }

    public function resolvedDeviceName(): string
    {
        $deviceName = trim((string) $this->input('device_name', ''));

        return $deviceName !== '' ? $deviceName : 'app';
    }
}
