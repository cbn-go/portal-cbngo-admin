<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Push\DestroyDevicePushTokenRequest;
use App\Http\Requests\Api\Push\StoreDevicePushTokenRequest;
use App\Models\DevicePushToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class DevicePushTokenController extends Controller
{
    public function store(StoreDevicePushTokenRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $token = $request->token();
        $tokenHash = DevicePushToken::hashToken($token);
        $deviceKey = $request->deviceKey();
        $now = now();

        $existing = null;

        if ($deviceKey !== null) {
            $existing = DevicePushToken::query()
                ->where('user_id', $user->id)
                ->where('device_key', $deviceKey)
                ->first();
        }

        if ($existing === null) {
            $existing = DevicePushToken::query()
                ->where('token_hash', $tokenHash)
                ->first();
        }

        if ($existing !== null && $existing->user_id !== $user->id) {
            // Token reassigned to another account (device switched users).
            $existing->forceFill([
                'user_id' => $user->id,
            ])->save();
        }

        if ($existing === null) {
            $existing = new DevicePushToken([
                'user_id' => $user->id,
            ]);
        }

        $existing->fill([
            'user_id' => $user->id,
            'platform' => $request->platform(),
            'token' => $token,
            'token_hash' => $tokenHash,
            'device_key' => $deviceKey ?? $existing->device_key,
            'last_seen_at' => $now,
            'invalidated_at' => null,
        ])->save();

        return response()->json([
            'device' => $this->serialize($existing),
        ], $existing->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function destroy(DestroyDevicePushTokenRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $query = DevicePushToken::query()->where('user_id', $user->id);

        if ($request->deviceKey() !== null) {
            $query->where('device_key', $request->deviceKey());
        } else {
            $query->where('token_hash', DevicePushToken::hashToken((string) $request->token()));
        }

        $query->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(DevicePushToken $device): array
    {
        return [
            'id' => $device->id,
            'platform' => $device->platform->value,
            'device_key' => $device->device_key,
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'invalidated_at' => $device->invalidated_at?->toIso8601String(),
        ];
    }
}
