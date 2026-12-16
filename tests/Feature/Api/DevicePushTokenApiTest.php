<?php

declare(strict_types=1);

use App\Models\DevicePushToken;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withToken;

test('POST /api/push-devices requires auth and active account', function (): void {
    postJson('/api/push-devices', [
        'token' => str_repeat('a', 40),
        'platform' => 'android',
    ])->assertUnauthorized();

    $inactive = User::factory()->create(['is_active' => false]);
    withToken($inactive->createToken('web')->plainTextToken)
        ->postJson('/api/push-devices', [
            'token' => str_repeat('b', 40),
            'platform' => 'ios',
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');
});

test('POST /api/push-devices upserts by device_key and clears invalidated_at', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    $token = str_repeat('c', 48);

    withToken($user->createToken('web')->plainTextToken)
        ->postJson('/api/push-devices', [
            'token' => $token,
            'platform' => 'android',
            'device_key' => 'pixel-9',
        ])
        ->assertCreated()
        ->assertJsonPath('device.platform', 'android')
        ->assertJsonPath('device.device_key', 'pixel-9')
        ->assertJsonPath('device.invalidated_at', null);

    expect(DevicePushToken::query()->where('user_id', $user->id)->count())->toBe(1);

    $row = DevicePushToken::query()->where('user_id', $user->id)->firstOrFail();
    $row->forceFill(['invalidated_at' => now()])->save();

    Auth::forgetGuards();

    $newToken = str_repeat('d', 48);
    withToken($user->createToken('web')->plainTextToken)
        ->postJson('/api/push-devices', [
            'token' => $newToken,
            'platform' => 'android',
            'device_key' => 'pixel-9',
        ])
        ->assertOk()
        ->assertJsonPath('device.device_key', 'pixel-9')
        ->assertJsonPath('device.invalidated_at', null);

    expect(DevicePushToken::query()->where('user_id', $user->id)->count())->toBe(1);
    expect($row->fresh()?->token)->toBe($newToken);
    expect($row->fresh()?->invalidated_at)->toBeNull();
});

test('POST /api/push-devices validates platform and token', function (): void {
    $user = User::factory()->create(['is_active' => true]);

    withToken($user->createToken('web')->plainTextToken)
        ->postJson('/api/push-devices', [
            'token' => 'short',
            'platform' => 'windows',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token', 'platform']);
});

test('DELETE /api/push-devices removes only the authenticated user device', function (): void {
    $owner = User::factory()->create(['is_active' => true]);
    $other = User::factory()->create(['is_active' => true]);

    $ownerToken = DevicePushToken::query()->create([
        'user_id' => $owner->id,
        'platform' => 'ios',
        'token' => str_repeat('e', 40),
        'token_hash' => DevicePushToken::hashToken(str_repeat('e', 40)),
        'device_key' => 'iphone-1',
        'last_seen_at' => now(),
    ]);

    DevicePushToken::query()->create([
        'user_id' => $other->id,
        'platform' => 'ios',
        'token' => str_repeat('f', 40),
        'token_hash' => DevicePushToken::hashToken(str_repeat('f', 40)),
        'device_key' => 'iphone-1',
        'last_seen_at' => now(),
    ]);

    deleteJson('/api/push-devices', ['device_key' => 'iphone-1'])->assertUnauthorized();

    withToken($owner->createToken('web')->plainTextToken)
        ->deleteJson('/api/push-devices', ['device_key' => 'iphone-1'])
        ->assertNoContent();

    expect(DevicePushToken::query()->find($ownerToken->id))->toBeNull();
    expect(DevicePushToken::query()->where('user_id', $other->id)->count())->toBe(1);

    Auth::forgetGuards();

    withToken($owner->createToken('web')->plainTextToken)
        ->deleteJson('/api/push-devices', [
            'token' => str_repeat('gone', 10),
        ])
        ->assertNoContent();
});
