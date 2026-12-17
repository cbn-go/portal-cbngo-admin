<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Push\UpdateNotificationPreferencesRequest;
use App\Models\User;
use App\Models\UserNotificationPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationPreferenceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $preference = $user->notificationPreference()->first();

        return response()->json($this->payload($preference));
    }

    public function update(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $preference = $user->notificationPreference()->first();

        if ($preference === null) {
            $preference = new UserNotificationPreference([
                'user_id' => $user->id,
                'push_enabled' => true,
                'enabled_kinds' => null,
                'enabled_departments' => null,
            ]);
        }

        if ($request->hasPushEnabled()) {
            $preference->push_enabled = $request->pushEnabled();
        }

        if ($request->hasEnabledKinds()) {
            $preference->enabled_kinds = $request->enabledKinds();
        }

        if ($request->hasEnabledDepartments()) {
            $preference->enabled_departments = $request->enabledDepartments();
        }

        $preference->save();

        return response()->json($this->payload($preference));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?UserNotificationPreference $preference): array
    {
        return [
            'preferences' => [
                'push_enabled' => $preference?->push_enabled ?? true,
                'enabled_kinds' => $preference !== null
                    ? $preference->resolvedKinds()
                    : UserNotificationPreference::defaultKinds(),
                'enabled_departments' => $preference !== null
                    ? $preference->resolvedDepartments()
                    : UserNotificationPreference::defaultDepartments(),
                'updated_at' => $preference?->updated_at?->toIso8601String(),
            ],
            'catalog' => [
                'kinds' => array_map(
                    static fn (EventAnnouncementKind $kind): array => [
                        'value' => $kind->value,
                        'label' => $kind->label(),
                    ],
                    EventAnnouncementKind::cases(),
                ),
                'departments' => array_map(
                    static fn (EventAnnouncementDepartment $department): array => [
                        'value' => $department->value,
                        'label' => $department->label(),
                    ],
                    EventAnnouncementDepartment::cases(),
                ),
            ],
        ];
    }
}
