<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Events;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Enums\UserRole;
use App\Models\EventAnnouncement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEventAnnouncementRequest extends FormRequest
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
            'kind' => ['sometimes', Rule::enum(EventAnnouncementKind::class)],
            'department' => ['sometimes', Rule::enum(EventAnnouncementDepartment::class)],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'body' => ['sometimes', 'required', 'string'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'action_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:http,https'],
            'action_label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'audience_roles' => ['sometimes', 'nullable', 'array'],
            'audience_roles.*' => ['string', Rule::enum(UserRole::class)],
            'audience_departments' => ['sometimes', 'nullable', 'array'],
            'audience_departments.*' => ['string', Rule::enum(EventAnnouncementDepartment::class)],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var EventAnnouncement|null $event */
            $event = $this->route('event');

            $effectiveKind = $this->has('kind')
                ? (string) $this->input('kind')
                : ($event?->kind->value ?? '');

            $effectiveStartsAt = $this->exists('starts_at')
                ? $this->input('starts_at')
                : $event?->starts_at?->toIso8601String();

            $effectiveEndsAt = $this->exists('ends_at')
                ? $this->input('ends_at')
                : $event?->ends_at?->toIso8601String();

            if ($effectiveKind === EventAnnouncementKind::EVENT->value && ($effectiveStartsAt === null || $effectiveStartsAt === '')) {
                $validator->errors()->add('starts_at', 'A data de início é obrigatória para eventos.');
            }

            if (is_string($effectiveStartsAt) && $effectiveStartsAt !== '' && is_string($effectiveEndsAt) && $effectiveEndsAt !== '') {
                if (Carbon::parse($effectiveEndsAt)->lt(Carbon::parse($effectiveStartsAt))) {
                    $validator->errors()->add('ends_at', 'A data de término deve ser igual ou posterior à data de início.');
                }
            }
        });
    }
}
