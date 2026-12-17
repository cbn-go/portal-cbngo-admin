<?php

declare(strict_types=1);

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Enums\EventAnnouncementStatus;
use App\Enums\UserRole;
use App\Models\EventAnnouncement;
use App\Models\User;
use App\Models\UserNotificationPreference;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\withToken;

test('notification preferences endpoints enforce authentication and active status', function (): void {
    getJson('/api/notification-preferences')->assertUnauthorized();
    putJson('/api/notification-preferences', ['push_enabled' => false])->assertUnauthorized();

    $inactive = User::factory()->create([
        'role' => UserRole::MINISTER,
        'is_active' => false,
    ]);
    $token = $inactive->createToken('mobile')->plainTextToken;

    withToken($token)
        ->getJson('/api/notification-preferences')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    Auth::forgetGuards();

    withToken($token)
        ->putJson('/api/notification-preferences', ['push_enabled' => false])
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');
});

test('GET /api/notification-preferences returns defaults and catalog without creating a row', function (): void {
    $user = User::factory()->create([
        'role' => UserRole::MINISTER,
        'is_active' => true,
    ]);

    $response = withToken($user->createToken('web')->plainTextToken)
        ->getJson('/api/notification-preferences')
        ->assertOk()
        ->assertJsonPath('preferences.push_enabled', true)
        ->assertJsonPath('preferences.enabled_kinds', ['event', 'announcement'])
        ->assertJsonPath('preferences.enabled_departments', [
            'convencao',
            'ormiban',
            'juban',
            'conselho_fiscal',
            'seteban',
        ])
        ->assertJsonPath('preferences.updated_at', null);

    expect($response->json('catalog.kinds'))->toHaveCount(count(EventAnnouncementKind::cases()));
    expect($response->json('catalog.departments'))->toHaveCount(count(EventAnnouncementDepartment::cases()));
    expect(UserNotificationPreference::query()->where('user_id', $user->id)->exists())->toBeFalse();
});

test('PUT /api/notification-preferences persists updates, supports empty arrays, isolates users, and validates enums', function (): void {
    $userA = User::factory()->create([
        'role' => UserRole::MINISTER,
        'is_active' => true,
    ]);
    $userB = User::factory()->create([
        'role' => UserRole::JUBAN_TREASURER,
        'is_active' => true,
    ]);

    $tokenA = $userA->createToken('mobile')->plainTextToken;
    $tokenB = $userB->createToken('web')->plainTextToken;

    // Invalid enum and invalid type return 422
    withToken($tokenA)
        ->putJson('/api/notification-preferences', [
            'push_enabled' => 'nao-booleano',
            'enabled_kinds' => ['invalido'],
            'enabled_departments' => ['inexistente'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['push_enabled', 'enabled_kinds.0', 'enabled_departments.0']);

    // Partial update deduplicating values
    Auth::forgetGuards();
    $updated = withToken($tokenA)
        ->putJson('/api/notification-preferences', [
            'enabled_kinds' => ['event', 'event'],
            'enabled_departments' => ['convencao', 'ormiban', 'ormiban'],
        ])
        ->assertOk()
        ->assertJsonPath('preferences.push_enabled', true)
        ->assertJsonPath('preferences.enabled_kinds', ['event'])
        ->assertJsonPath('preferences.enabled_departments', ['convencao', 'ormiban']);

    expect($updated->json('preferences.updated_at'))->toBeString();

    // Explicit empty array opt-out is persisted as [] (not reverted to defaults)
    Auth::forgetGuards();
    withToken($tokenA)
        ->putJson('/api/notification-preferences', [
            'push_enabled' => false,
            'enabled_kinds' => [],
        ])
        ->assertOk()
        ->assertJsonPath('preferences.push_enabled', false)
        ->assertJsonPath('preferences.enabled_kinds', [])
        ->assertJsonPath('preferences.enabled_departments', ['convencao', 'ormiban']);

    // GET reflects persisted state for user A
    Auth::forgetGuards();
    withToken($tokenA)
        ->getJson('/api/notification-preferences')
        ->assertOk()
        ->assertJsonPath('preferences.push_enabled', false)
        ->assertJsonPath('preferences.enabled_kinds', [])
        ->assertJsonPath('preferences.enabled_departments', ['convencao', 'ormiban']);

    // User B remains isolated with defaults
    Auth::forgetGuards();
    withToken($tokenB)
        ->getJson('/api/notification-preferences')
        ->assertOk()
        ->assertJsonPath('preferences.push_enabled', true)
        ->assertJsonPath('preferences.enabled_kinds', ['event', 'announcement']);
});

test('GET /api/events/{event} resolves by slug and uuid while enforcing audience and status policy', function (): void {
    $minister = User::factory()->create([
        'role' => UserRole::MINISTER,
        'is_active' => true,
    ]);
    $token = $minister->createToken('mobile')->plainTextToken;

    $visible = EventAnnouncement::factory()->create([
        'status' => EventAnnouncementStatus::PUBLISHED,
        'title' => 'Assembleia Geral 2026',
        'slug' => 'assembleia-geral-2026',
        'audience_roles' => [UserRole::MINISTER->value],
        'audience_departments' => null,
        'is_public' => false,
        'published_at' => now(),
    ]);

    $outOfAudience = EventAnnouncement::factory()->create([
        'status' => EventAnnouncementStatus::PUBLISHED,
        'title' => 'Reunião Conselho Fiscal',
        'slug' => 'reuniao-conselho-fiscal',
        'audience_roles' => [UserRole::FISCAL_COUNCIL->value],
        'audience_departments' => null,
        'is_public' => false,
        'published_at' => now(),
    ]);

    $draft = EventAnnouncement::factory()->draft()->create([
        'title' => 'Rascunho Interno',
        'slug' => 'rascunho-interno',
        'audience_roles' => null,
        'audience_departments' => null,
    ]);

    withToken($token)
        ->getJson("/api/events/{$visible->slug}")
        ->assertOk()
        ->assertJsonPath('event.id', $visible->id)
        ->assertJsonPath('event.slug', 'assembleia-geral-2026');

    Auth::forgetGuards();
    withToken($token)
        ->getJson("/api/events/{$visible->uuid}")
        ->assertOk()
        ->assertJsonPath('event.id', $visible->id);

    Auth::forgetGuards();
    withToken($token)
        ->getJson("/api/events/{$outOfAudience->slug}")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();
    withToken($token)
        ->getJson("/api/events/{$draft->slug}")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();
    withToken($token)
        ->getJson('/api/events/slug-inexistente-xyz')
        ->assertNotFound();
});
