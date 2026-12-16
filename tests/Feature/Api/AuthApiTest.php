<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withToken;

beforeEach(function (): void {
    RateLimiter::clear('api-login');
});

test('GET /api/health returns ok status publicly', function (): void {
    getJson('/api/health')
        ->assertOk()
        ->assertExactJson([
            'ok' => true,
            'status' => 'ok',
        ]);
});

test('POST /api/auth/login authenticates with email and returns bearer token, user, roles, and abilities without sensitive fields', function (): void {
    $user = User::factory()->create([
        'name' => 'Pr. João Silva',
        'email' => 'pastor@cbngo.org.br',
        'cpf' => '52998224725',
        'password' => 'SenhaForte123!',
        'role' => UserRole::MINISTER,
        'is_active' => true,
        'must_set_password' => false,
    ]);

    $response = postJson('/api/auth/login', [
        'email' => 'pastor@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'device_name' => 'web-chrome',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'token',
            'token_type',
            'expires_at',
            'user' => [
                'id',
                'name',
                'email',
                'role',
                'role_label',
                'church_id',
                'content_church_id',
                'avatar_url',
                'must_set_password',
            ],
            'roles',
            'abilities',
        ])
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.name', 'Pr. João Silva')
        ->assertJsonPath('user.email', 'pastor@cbngo.org.br')
        ->assertJsonPath('user.role', 'minister')
        ->assertJsonPath('user.role_label', 'Ministro Ormiban')
        ->assertJsonPath('user.must_set_password', false)
        ->assertJsonPath('roles', ['minister'])
        ->assertJsonPath('abilities', [
            'module:igrejas',
            'panel:ormiban',
            'strategy:view',
        ])
        ->assertJsonMissingPath('user.password')
        ->assertJsonMissingPath('user.remember_token')
        ->assertJsonMissingPath('user.cpf');

    expect($response->json('token'))->toBeString();
    expect($response->json('token'))->not->toBeEmpty();
    expect($response->json('expires_at'))->toBeString();
    expect($response->json('expires_at'))->not->toBeEmpty();

    $token = PersonalAccessToken::query()->first();
    expect($token)->not->toBeNull();
    expect($token->name)->toBe('web-chrome');
    expect($token->tokenable_id)->toBe($user->id);
});

test('POST /api/auth/login authenticates with case-insensitive trimmed identifier email', function (): void {
    User::factory()->create([
        'email' => 'pastor@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'role' => UserRole::SUPER_ADMIN,
        'is_active' => true,
    ]);

    postJson('/api/auth/login', [
        'identifier' => '  Pastor@CBNGO.org.br  ',
        'password' => 'SenhaForte123!',
    ])->assertOk()
        ->assertJsonPath('user.email', 'pastor@cbngo.org.br')
        ->assertJsonPath('roles', ['super_admin']);

    expect(PersonalAccessToken::query()->first()?->name)->toBe('app');
});

test('POST /api/auth/login authenticates with formatted or unformatted CPF identifier', function (): void {
    $user = User::factory()->create([
        'email' => 'ministro-cpf@cbngo.org.br',
        'cpf' => '52998224725',
        'password' => 'SenhaForte123!',
        'role' => UserRole::MINISTER,
        'is_active' => true,
    ]);

    postJson('/api/auth/login', [
        'identifier' => '529.982.247-25',
        'password' => 'SenhaForte123!',
        'device_name' => 'ios-iphone',
    ])->assertOk()
        ->assertJsonPath('user.id', $user->id);

    postJson('/api/auth/login', [
        'identifier' => '52998224725',
        'password' => 'SenhaForte123!',
        'device_name' => 'android-pixel',
    ])->assertOk()
        ->assertJsonPath('user.id', $user->id);

    expect(PersonalAccessToken::query()->count())->toBe(2);
});

test('POST /api/auth/login validates required identifier/email and password', function (): void {
    postJson('/api/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['identifier', 'email', 'password']);

    postJson('/api/auth/login', ['email' => 'pastor@cbngo.org.br'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);
});

test('POST /api/auth/login returns uniform 422 error for wrong password, unknown email, invalid CPF, or null password without creating tokens', function (): void {
    User::factory()->create([
        'email' => 'existe@cbngo.org.br',
        'password' => 'SenhaCorreta123!',
        'is_active' => true,
    ]);

    User::factory()->create([
        'email' => 'primeiro-acesso@cbngo.org.br',
        'cpf' => '52998224725',
        'password' => null,
        'must_set_password' => true,
        'is_active' => true,
    ]);

    $wrongPassword = postJson('/api/auth/login', [
        'email' => 'existe@cbngo.org.br',
        'password' => 'SenhaErrada',
    ])->assertUnprocessable();

    $unknownEmail = postJson('/api/auth/login', [
        'email' => 'naoexiste@cbngo.org.br',
        'password' => 'SenhaErrada',
    ])->assertUnprocessable();

    $invalidCpf = postJson('/api/auth/login', [
        'identifier' => '111.111.111-11',
        'password' => 'SenhaErrada',
    ])->assertUnprocessable();

    $nullPassword = postJson('/api/auth/login', [
        'email' => 'primeiro-acesso@cbngo.org.br',
        'password' => 'QualquerSenha',
    ])->assertUnprocessable();

    expect($wrongPassword->json('message'))
        ->toBe($unknownEmail->json('message'))
        ->toBe($invalidCpf->json('message'))
        ->toBe($nullPassword->json('message'));

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

test('POST /api/auth/login returns 403 for inactive user with valid password and 422 with wrong password', function (): void {
    User::factory()->create([
        'email' => 'inativo@cbngo.org.br',
        'password' => 'SenhaValida123!',
        'is_active' => false,
    ]);

    postJson('/api/auth/login', [
        'email' => 'inativo@cbngo.org.br',
        'password' => 'SenhaErrada',
    ])->assertUnprocessable();

    postJson('/api/auth/login', [
        'email' => 'inativo@cbngo.org.br',
        'password' => 'SenhaValida123!',
    ])->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

test('GET /api/me returns authenticated user, roles, and real-time abilities without sensitive fields', function (): void {
    $user = User::factory()->create([
        'name' => 'Tesoureiro JUBAN',
        'email' => 'tesouraria@cbngo.org.br',
        'cpf' => '52998224725',
        'password' => 'SenhaForte123!',
        'role' => UserRole::JUBAN_TREASURER,
        'is_active' => true,
    ]);

    $token = postJson('/api/auth/login', [
        'email' => 'tesouraria@cbngo.org.br',
        'password' => 'SenhaForte123!',
    ])->assertOk()->json('token');

    withToken($token)
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.email', 'tesouraria@cbngo.org.br')
        ->assertJsonPath('user.role', 'juban_treasurer')
        ->assertJsonPath('roles', ['juban_treasurer'])
        ->assertJsonPath('abilities', [
            'juban:treasury.manage',
            'juban:treasury.view',
            'module:financeiro',
            'panel:juban',
        ])
        ->assertJsonMissingPath('user.password')
        ->assertJsonMissingPath('user.remember_token')
        ->assertJsonMissingPath('user.cpf');

    // Role change in DB reflects immediately on next /api/me call.
    $user->forceFill(['role' => UserRole::FISCAL_COUNCIL])->save();
    Auth::forgetGuards();

    withToken($token)
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.role', 'fiscal_council')
        ->assertJsonPath('roles', ['fiscal_council'])
        ->assertJsonPath('abilities', [
            'module:financeiro',
            'panel:conselho-fiscal',
        ]);
});

test('GET /api/me returns 401 JSON when unauthenticated even without Accept application/json header', function (): void {
    get('/api/me')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/json');

    withToken('invalid-bearer-token')
        ->getJson('/api/me')
        ->assertUnauthorized();
});

test('GET /api/me rejects expired token with 401', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    $newToken = $user->createToken('mobile-ios', ['*'], now()->subMinute());

    withToken($newToken->plainTextToken)
        ->getJson('/api/me')
        ->assertUnauthorized();
});

test('GET /api/me returns 403 account_inactive if user is deactivated after token issuance', function (): void {
    $user = User::factory()->create([
        'email' => 'ativo@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'is_active' => true,
    ]);

    $token = postJson('/api/auth/login', [
        'email' => 'ativo@cbngo.org.br',
        'password' => 'SenhaForte123!',
    ])->assertOk()->json('token');

    $user->forceFill(['is_active' => false])->save();
    Auth::forgetGuards();

    withToken($token)
        ->getJson('/api/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');
});

test('POST /api/auth/logout revokes only the current device token and preserves other devices', function (): void {
    User::factory()->create([
        'email' => 'multi@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'is_active' => true,
    ]);

    $webToken = postJson('/api/auth/login', [
        'email' => 'multi@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'device_name' => 'web-chrome',
    ])->assertOk()->json('token');

    $mobileToken = postJson('/api/auth/login', [
        'email' => 'multi@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'device_name' => 'mobile-expo',
    ])->assertOk()->json('token');

    expect(PersonalAccessToken::query()->count())->toBe(2);

    withToken($webToken)
        ->postJson('/api/auth/logout')
        ->assertNoContent();

    expect(PersonalAccessToken::query()->count())->toBe(1);

    Auth::forgetGuards();

    withToken($webToken)
        ->getJson('/api/me')
        ->assertUnauthorized();

    Auth::forgetGuards();

    withToken($mobileToken)
        ->getJson('/api/me')
        ->assertOk();
});

test('POST /api/auth/logout with all_devices true revokes all tokens for the user', function (): void {
    User::factory()->create([
        'email' => 'alldevices@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'is_active' => true,
    ]);

    $webToken = postJson('/api/auth/login', [
        'email' => 'alldevices@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'device_name' => 'web-chrome',
    ])->assertOk()->json('token');

    $mobileToken = postJson('/api/auth/login', [
        'email' => 'alldevices@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'device_name' => 'mobile-expo',
    ])->assertOk()->json('token');

    withToken($webToken)
        ->postJson('/api/auth/logout', ['all_devices' => true])
        ->assertNoContent();

    expect(PersonalAccessToken::query()->count())->toBe(0);

    Auth::forgetGuards();

    withToken($webToken)->getJson('/api/me')->assertUnauthorized();
    Auth::forgetGuards();
    withToken($mobileToken)->getJson('/api/me')->assertUnauthorized();
});

test('POST /api/auth/logout requires authentication and allows inactive users to revoke their own token', function (): void {
    postJson('/api/auth/logout')->assertUnauthorized();

    $user = User::factory()->create(['is_active' => true]);
    $token = $user->createToken('web')->plainTextToken;

    $user->forceFill(['is_active' => false])->save();

    withToken($token)
        ->postJson('/api/auth/logout')
        ->assertNoContent();

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

test('POST /api/auth/login throttles after 5 attempts per minute for the same identifier and IP without blocking other identifiers', function (): void {
    User::factory()->create([
        'email' => 'outro@cbngo.org.br',
        'password' => 'SenhaForte123!',
        'is_active' => true,
    ]);

    for ($i = 0; $i < 5; $i++) {
        postJson('/api/auth/login', [
            'email' => 'alvo@cbngo.org.br',
            'password' => 'SenhaErrada',
        ])->assertUnprocessable();
    }

    postJson('/api/auth/login', [
        'email' => 'alvo@cbngo.org.br',
        'password' => 'SenhaErrada',
    ])->assertTooManyRequests()
        ->assertHeader('Retry-After');

    // Different identifier from same IP is still allowed (below secondary 20/min IP ceiling).
    postJson('/api/auth/login', [
        'email' => 'outro@cbngo.org.br',
        'password' => 'SenhaForte123!',
    ])->assertOk();
});

test('GET /api/me enforces api rate limiting', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    $token = $user->createToken('load-test')->plainTextToken;

    for ($i = 0; $i < 60; $i++) {
        withToken($token)->getJson('/api/me')->assertOk();
    }

    withToken($token)
        ->getJson('/api/me')
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});
