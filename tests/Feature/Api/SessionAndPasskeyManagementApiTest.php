<?php

declare(strict_types=1);

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\withToken;

test('GET /api/passkeys lists only authenticated user passkeys without public_key and enforces auth/active status', function (): void {
    getJson('/api/passkeys')->assertUnauthorized();

    $inactive = User::factory()->create(['is_active' => false]);
    withToken($inactive->createToken('web')->plainTextToken)
        ->getJson('/api/passkeys')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    Auth::forgetGuards();

    $user = User::factory()->create(['is_active' => true]);
    $other = User::factory()->create(['is_active' => true]);

    $older = Passkey::factory()->create([
        'user_id' => $user->id,
        'name' => 'Notebook Antigo',
        'created_at' => now()->subDay(),
    ]);
    $newer = Passkey::factory()->create([
        'user_id' => $user->id,
        'name' => 'MacBook Novo',
        'created_at' => now(),
    ]);
    Passkey::factory()->create([
        'user_id' => $other->id,
        'name' => 'Passkey de Outro Usuário',
    ]);

    withToken($user->createToken('web')->plainTextToken)
        ->getJson('/api/passkeys')
        ->assertOk()
        ->assertJsonCount(2, 'passkeys')
        ->assertJsonPath('passkeys.0.id', $newer->id)
        ->assertJsonPath('passkeys.0.name', 'MacBook Novo')
        ->assertJsonPath('passkeys.1.id', $older->id)
        ->assertJsonMissingPath('passkeys.0.public_key');
});

test('PATCH /api/passkeys/{passkey} renames own passkey, rejects blank names, and blocks IDOR with 403', function (): void {
    $owner = User::factory()->create(['is_active' => true]);
    $intruder = User::factory()->create(['is_active' => true]);

    $passkey = Passkey::factory()->create([
        'user_id' => $owner->id,
        'name' => 'Nome Original',
    ]);

    patchJson("/api/passkeys/{$passkey->id}", ['name' => 'Sem Auth'])->assertUnauthorized();

    withToken($owner->createToken('web')->plainTextToken)
        ->patchJson("/api/passkeys/{$passkey->id}", ['name' => '   '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    Auth::forgetGuards();

    withToken($owner->createToken('web')->plainTextToken)
        ->patchJson("/api/passkeys/{$passkey->id}", ['name' => '  Chrome Trabalho  '])
        ->assertOk()
        ->assertJsonPath('passkey.id', $passkey->id)
        ->assertJsonPath('passkey.name', 'Chrome Trabalho');

    expect($passkey->fresh()?->name)->toBe('Chrome Trabalho');

    Auth::forgetGuards();

    withToken($intruder->createToken('web')->plainTextToken)
        ->patchJson("/api/passkeys/{$passkey->id}", ['name' => 'Sequestrado'])
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    expect($passkey->fresh()?->name)->toBe('Chrome Trabalho');
});

test('DELETE /api/passkeys/{passkey} removes own passkey and blocks IDOR with 403', function (): void {
    $owner = User::factory()->create(['is_active' => true]);
    $intruder = User::factory()->create(['is_active' => true]);

    $passkey = Passkey::factory()->create(['user_id' => $owner->id]);

    deleteJson("/api/passkeys/{$passkey->id}")->assertUnauthorized();

    withToken($intruder->createToken('web')->plainTextToken)
        ->deleteJson("/api/passkeys/{$passkey->id}")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    expect(Passkey::query()->find($passkey->id))->not->toBeNull();

    Auth::forgetGuards();

    withToken($owner->createToken('web')->plainTextToken)
        ->deleteJson("/api/passkeys/{$passkey->id}")
        ->assertNoContent();

    expect(Passkey::query()->find($passkey->id))->toBeNull();
});

test('GET /api/auth/sessions lists only active user sessions, marks current device, hides token hash, and excludes expired tokens', function (): void {
    getJson('/api/auth/sessions')->assertUnauthorized();

    $user = User::factory()->create(['is_active' => true]);
    $other = User::factory()->create(['is_active' => true]);

    $current = $user->createToken('web-chrome', ['*'], now()->addDays(30));
    $mobile = $user->createToken('mobile-ios', ['*'], now()->addDays(30));
    // Token expirado por expires_at
    $user->createToken('expired-old', ['*'], now()->subMinute());
    // Token de outro usuário
    $other->createToken('other-device', ['*'], now()->addDays(30));

    $response = withToken($current->plainTextToken)
        ->getJson('/api/auth/sessions')
        ->assertOk()
        ->assertJsonCount(2, 'sessions')
        ->assertJsonPath('sessions.0.id', $current->accessToken->id)
        ->assertJsonPath('sessions.0.name', 'web-chrome')
        ->assertJsonPath('sessions.0.is_current', true)
        ->assertJsonPath('sessions.1.id', $mobile->accessToken->id)
        ->assertJsonPath('sessions.1.name', 'mobile-ios')
        ->assertJsonPath('sessions.1.is_current', false)
        ->assertJsonMissingPath('sessions.0.token');

    expect($response->json('sessions.0.expires_at'))->toBeString();
});

test('DELETE /api/auth/sessions/{tokenId} revokes own session, blocks IDOR with 403, and returns 404 for missing token', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    $other = User::factory()->create(['is_active' => true]);

    $web = $user->createToken('web-chrome');
    $mobile = $user->createToken('mobile-android');
    $otherToken = $other->createToken('other-web');

    // Anti-IDOR
    withToken($web->plainTextToken)
        ->deleteJson("/api/auth/sessions/{$otherToken->accessToken->id}")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    expect(PersonalAccessToken::query()->find($otherToken->accessToken->id))->not->toBeNull();

    // Missing token -> 404
    Auth::forgetGuards();
    withToken($web->plainTextToken)
        ->deleteJson('/api/auth/sessions/999999')
        ->assertNotFound();

    // Revoke other device of same user
    Auth::forgetGuards();
    withToken($web->plainTextToken)
        ->deleteJson("/api/auth/sessions/{$mobile->accessToken->id}")
        ->assertNoContent();

    Auth::forgetGuards();
    withToken($mobile->plainTextToken)->getJson('/api/me')->assertUnauthorized();

    Auth::forgetGuards();
    withToken($web->plainTextToken)->getJson('/api/me')->assertOk();

    // Revoke current token itself
    Auth::forgetGuards();
    withToken($web->plainTextToken)
        ->deleteJson("/api/auth/sessions/{$web->accessToken->id}")
        ->assertNoContent();

    Auth::forgetGuards();
    withToken($web->plainTextToken)->getJson('/api/me')->assertUnauthorized();
});

test('DELETE /api/auth/sessions revokes all other sessions while preserving the current token and other users', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    $other = User::factory()->create(['is_active' => true]);

    $current = $user->createToken('web-current');
    $mobile = $user->createToken('mobile-1');
    $tablet = $user->createToken('tablet-2');
    $otherToken = $other->createToken('other-user');

    withToken($current->plainTextToken)
        ->deleteJson('/api/auth/sessions')
        ->assertOk()
        ->assertExactJson(['revoked_count' => 2]);

    Auth::forgetGuards();
    withToken($current->plainTextToken)->getJson('/api/me')->assertOk();

    Auth::forgetGuards();
    withToken($mobile->plainTextToken)->getJson('/api/me')->assertUnauthorized();

    Auth::forgetGuards();
    withToken($tablet->plainTextToken)->getJson('/api/me')->assertUnauthorized();

    Auth::forgetGuards();
    withToken($otherToken->plainTextToken)->getJson('/api/me')->assertOk();
});
