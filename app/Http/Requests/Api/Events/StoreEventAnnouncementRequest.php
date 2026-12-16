<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Events;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(EventAnnouncementKind::class)],
            'department' => ['required', Rule::enum(EventAnnouncementDepartment::class)],
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'action_url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'action_label' => ['nullable', 'string', 'max:100'],
            'starts_at' => ['required_if:kind,event', 'nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'audience_roles' => ['nullable', 'array'],
            'audience_roles.*' => ['string', Rule::enum(UserRole::class)],
            'audience_departments' => ['nullable', 'array'],
            'audience_departments.*' => ['string', Rule::enum(EventAnnouncementDepartment::class)],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }
}
