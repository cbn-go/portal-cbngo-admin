<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Push;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNotificationPreferencesRequest extends FormRequest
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
            'push_enabled' => ['sometimes', 'boolean'],
            'enabled_kinds' => ['sometimes', 'array'],
            'enabled_kinds.*' => ['string', Rule::enum(EventAnnouncementKind::class)],
            'enabled_departments' => ['sometimes', 'array'],
            'enabled_departments.*' => ['string', Rule::enum(EventAnnouncementDepartment::class)],
        ];
    }

    public function hasPushEnabled(): bool
    {
        return array_key_exists('push_enabled', $this->validated());
    }

    public function pushEnabled(): bool
    {
        return (bool) $this->validated('push_enabled');
    }

    public function hasEnabledKinds(): bool
    {
        return array_key_exists('enabled_kinds', $this->validated());
    }

    /**
     * @return list<string>
     */
    public function enabledKinds(): array
    {
        /** @var list<string> $kinds */
        $kinds = $this->validated('enabled_kinds', []);

        return array_values(array_unique($kinds));
    }

    public function hasEnabledDepartments(): bool
    {
        return array_key_exists('enabled_departments', $this->validated());
    }

    /**
     * @return list<string>
     */
    public function enabledDepartments(): array
    {
        /** @var list<string> $departments */
        $departments = $this->validated('enabled_departments', []);

        return array_values(array_unique($departments));
    }
}
