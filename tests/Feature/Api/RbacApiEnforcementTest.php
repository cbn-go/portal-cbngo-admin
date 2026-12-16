<?php

declare(strict_types=1);

use App\Enums\AppModule;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Church;
use App\Models\Document;
use App\Models\JubanTransaction;
use App\Models\Minister;
use App\Models\News;
use App\Models\User;
use App\Support\AppAbilities;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withToken;

/**
 * Matriz oficial papel × módulos permitidos (issue #179).
 *
 * @return array<string, array{role: UserRole, withChurch: bool, allowed: list<string>}>
 */
function rbacRoleMatrix(): array
{
    return [
        'super_admin' => [
            'role' => UserRole::SUPER_ADMIN,
            'withChurch' => false,
            'allowed' => ['financeiro', 'eventos', 'igrejas', 'pastores', 'site', 'documentos'],
        ],
        'convention_editor' => [
            'role' => UserRole::CONVENTION_EDITOR,
            'withChurch' => false,
            'allowed' => ['financeiro', 'eventos', 'igrejas', 'pastores', 'site'],
        ],
        'juban_treasurer' => [
            'role' => UserRole::JUBAN_TREASURER,
            'withChurch' => false,
            'allowed' => ['financeiro'],
        ],
        'juban_president' => [
            'role' => UserRole::JUBAN_PRESIDENT,
            'withChurch' => false,
            'allowed' => ['financeiro'],
        ],
        'fiscal_council' => [
            'role' => UserRole::FISCAL_COUNCIL,
            'withChurch' => false,
            'allowed' => ['financeiro'],
        ],
        'minister' => [
            'role' => UserRole::MINISTER,
            'withChurch' => false,
            'allowed' => ['igrejas'],
        ],
        'author' => [
            'role' => UserRole::AUTHOR,
            'withChurch' => false,
            'allowed' => ['site'],
        ],
        'church_representative_with_church' => [
            'role' => UserRole::CHURCH_REPRESENTATIVE,
            'withChurch' => true,
            'allowed' => ['site'],
        ],
        'church_representative_without_church' => [
            'role' => UserRole::CHURCH_REPRESENTATIVE,
            'withChurch' => false,
            'allowed' => [],
        ],
        'seteban_site_editor' => [
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'withChurch' => false,
            'allowed' => ['site'],
        ],
        'seteban_secretary' => [
            'role' => UserRole::SETEBAN_SECRETARY,
            'withChurch' => false,
            'allowed' => [],
        ],
    ];
}

test('GET /api/modules and GET /api/modules/{module} enforce the full 10-role × 6-module RBAC matrix', function (
    UserRole $role,
    bool $withChurch,
    array $allowed,
): void {
    $church = $withChurch ? Church::factory()->create() : null;

    $user = User::factory()->create([
        'role' => $role,
        'church_id' => $church?->id,
        'is_active' => true,
        'can_access_seteban_inscricoes' => false,
        'can_access_seteban_site' => false,
    ]);

    $token = $user->createToken('rbac-test')->plainTextToken;

    $listResponse = withToken($token)->getJson('/api/modules')->assertOk();
    $returnedIds = collect($listResponse->json('modules'))->pluck('id')->all();

    expect($returnedIds)->toBe($allowed);

    foreach (AppModule::cases() as $module) {
        Auth::forgetGuards();

        $response = withToken($token)->getJson('/api/modules/'.$module->value);

        if (in_array($module->value, $allowed, true)) {
            $response->assertOk()
                ->assertJsonPath('module.id', $module->value)
                ->assertJsonPath('module.ability', $module->ability())
                ->assertJsonStructure([
                    'module' => ['id', 'label', 'ability', 'allowed_actions'],
                ]);

            expect(Gate::forUser($user)->allows($module->ability()))->toBeTrue();
            expect(AppAbilities::forUser($user))->toContain($module->ability());
        } else {
            $response->assertForbidden()
                ->assertExactJson([
                    'message' => 'Você não tem permissão para acessar este recurso.',
                    'code' => 'forbidden',
                ]);

            expect(Gate::forUser($user)->allows($module->ability()))->toBeFalse();
            expect(AppAbilities::forUser($user))->not->toContain($module->ability());
        }
    }
})->with(rbacRoleMatrix());

test('extra can_access_seteban_site flag grants access to site module and seteban_site.manage action', function (): void {
    $user = User::factory()->create([
        'role' => UserRole::SETEBAN_SECRETARY,
        'is_active' => true,
        'can_access_seteban_site' => true,
    ]);

    $token = $user->createToken('flag-test')->plainTextToken;

    withToken($token)
        ->getJson('/api/modules')
        ->assertOk()
        ->assertJsonCount(1, 'modules')
        ->assertJsonPath('modules.0.id', 'site')
        ->assertJsonPath('modules.0.allowed_actions', ['seteban_site.manage']);

    Auth::forgetGuards();

    withToken($token)
        ->getJson('/api/modules/site')
        ->assertOk()
        ->assertJsonPath('module.id', 'site')
        ->assertJsonPath('module.allowed_actions', ['seteban_site.manage']);
});

test('GET /api/modules/{module} returns allowed_actions derived from real Laravel Policies', function (): void {
    $treasurer = User::factory()->create(['role' => UserRole::JUBAN_TREASURER, 'is_active' => true]);
    $president = User::factory()->create(['role' => UserRole::JUBAN_PRESIDENT, 'is_active' => true]);
    $council = User::factory()->create(['role' => UserRole::FISCAL_COUNCIL, 'is_active' => true]);
    $church = Church::factory()->create();
    $ministerWithChurch = User::factory()->create([
        'role' => UserRole::MINISTER,
        'church_id' => $church->id,
        'is_active' => true,
    ]);
    $ministerWithoutChurch = User::factory()->create([
        'role' => UserRole::MINISTER,
        'church_id' => null,
        'is_active' => true,
    ]);
    $superAdmin = User::factory()->create(['role' => UserRole::SUPER_ADMIN, 'is_active' => true]);

    withToken($treasurer->createToken('t')->plainTextToken)
        ->getJson('/api/modules/financeiro')
        ->assertOk()
        ->assertJsonPath('module.allowed_actions', [
            'reports.create',
            'reports.view',
            'transactions.create',
            'transactions.export',
            'transactions.view',
        ]);

    Auth::forgetGuards();

    withToken($president->createToken('p')->plainTextToken)
        ->getJson('/api/modules/financeiro')
        ->assertOk()
        ->assertJsonPath('module.allowed_actions', [
            'reports.view',
            'transactions.export',
            'transactions.view',
        ]);

    Auth::forgetGuards();

    withToken($council->createToken('c')->plainTextToken)
        ->getJson('/api/modules/financeiro')
        ->assertOk()
        ->assertJsonPath('module.allowed_actions', [
            'reports.view',
        ]);

    Auth::forgetGuards();

    withToken($ministerWithChurch->createToken('m1')->plainTextToken)
        ->getJson('/api/modules/igrejas')
        ->assertOk()
        ->assertJsonPath('module.allowed_actions', [
            'churches.create',
            'churches.view',
        ]);

    Auth::forgetGuards();

    withToken($ministerWithoutChurch->createToken('m2')->plainTextToken)
        ->getJson('/api/modules/igrejas')
        ->assertOk()
        ->assertJsonPath('module.allowed_actions', [
            'churches.view',
        ]);

    Auth::forgetGuards();

    withToken($superAdmin->createToken('sa')->plainTextToken)
        ->getJson('/api/modules/documentos')
        ->assertOk()
        ->assertJsonPath('module.allowed_actions', [
            'documents.create',
            'documents.view',
        ]);
});

test('GET /api/modules and GET /api/modules/{module} return 401 when unauthenticated, 403 account_inactive for inactive users, and 404 for unknown modules', function (): void {
    get('/api/modules')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/json');

    getJson('/api/modules/financeiro')->assertUnauthorized();

    $inactiveAdmin = User::factory()->create([
        'role' => UserRole::SUPER_ADMIN,
        'is_active' => false,
    ]);
    $inactiveToken = $inactiveAdmin->createToken('inactive')->plainTextToken;

    withToken($inactiveToken)
        ->getJson('/api/modules')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    Auth::forgetGuards();

    withToken($inactiveToken)
        ->getJson('/api/modules/financeiro')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    Auth::forgetGuards();

    $activeAdmin = User::factory()->create([
        'role' => UserRole::SUPER_ADMIN,
        'is_active' => true,
    ]);

    withToken($activeAdmin->createToken('admin')->plainTextToken)
        ->getJson('/api/modules/inexistente')
        ->assertNotFound();
});

test('role downgrade in DB immediately revokes access to restricted modules on existing tokens', function (): void {
    $user = User::factory()->create([
        'role' => UserRole::SUPER_ADMIN,
        'is_active' => true,
    ]);
    $token = $user->createToken('web')->plainTextToken;

    withToken($token)
        ->getJson('/api/modules/documentos')
        ->assertOk();

    $user->forceFill(['role' => UserRole::MINISTER])->save();
    Auth::forgetGuards();

    withToken($token)
        ->getJson('/api/modules/documentos')
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');
});

test('api.ability middleware enforces single and pipe-delimited abilities with 403 forbidden JSON', function (): void {
    Route::middleware(['api', 'auth:sanctum', 'api.active', 'api.ability:juban:treasury.manage'])
        ->post('/api/_test/juban-manage', static fn (): JsonResponse => response()->json(['ok' => true]));

    Route::middleware(['api', 'auth:sanctum', 'api.active', 'api.ability:seteban:inscricoes.view|seteban:site.manage'])
        ->get('/api/_test/seteban-any', static fn (): JsonResponse => response()->json(['ok' => true]));

    $treasurer = User::factory()->create(['role' => UserRole::JUBAN_TREASURER, 'is_active' => true]);
    $president = User::factory()->create(['role' => UserRole::JUBAN_PRESIDENT, 'is_active' => true]);
    $secretary = User::factory()->create(['role' => UserRole::SETEBAN_SECRETARY, 'is_active' => true]);
    $minister = User::factory()->create(['role' => UserRole::MINISTER, 'is_active' => true]);

    withToken($treasurer->createToken('t')->plainTextToken)
        ->postJson('/api/_test/juban-manage')
        ->assertOk();

    Auth::forgetGuards();

    withToken($president->createToken('p')->plainTextToken)
        ->postJson('/api/_test/juban-manage')
        ->assertForbidden()
        ->assertExactJson([
            'message' => 'Você não tem permissão para acessar este recurso.',
            'code' => 'forbidden',
        ]);

    Auth::forgetGuards();

    withToken($secretary->createToken('s')->plainTextToken)
        ->getJson('/api/_test/seteban-any')
        ->assertOk();

    Auth::forgetGuards();

    withToken($minister->createToken('m')->plainTextToken)
        ->getJson('/api/_test/seteban-any')
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');
});

test('API rejects actions outside existing Laravel Policies with 403 forbidden JSON including tenant isolation', function (): void {
    Route::middleware(['api', 'auth:sanctum', 'api.active'])->group(function (): void {
        Route::post('/api/_test/policies/juban-transactions', function (): JsonResponse {
            Gate::authorize('create', JubanTransaction::class);

            return response()->json(['ok' => true]);
        });

        Route::post('/api/_test/policies/documents', function (): JsonResponse {
            Gate::authorize('create', Document::class);

            return response()->json(['ok' => true]);
        });

        Route::post('/api/_test/policies/ministers', function (): JsonResponse {
            Gate::authorize('create', Minister::class);

            return response()->json(['ok' => true]);
        });

        Route::put('/api/_test/policies/churches/{id}', function (int $id): JsonResponse {
            $church = Church::withoutGlobalScopes()->findOrFail($id);
            Gate::authorize('update', $church);

            return response()->json(['ok' => true]);
        });

        Route::put('/api/_test/policies/articles/{id}', function (int $id): JsonResponse {
            $article = Article::withoutGlobalScopes()->findOrFail($id);
            Gate::authorize('update', $article);

            return response()->json(['ok' => true]);
        });

        Route::put('/api/_test/policies/news/{id}', function (int $id): JsonResponse {
            $news = News::withoutGlobalScopes()->findOrFail($id);
            Gate::authorize('update', $news);

            return response()->json(['ok' => true]);
        });
    });

    // JUBAN president cannot create transactions (read-only)
    $president = User::factory()->create(['role' => UserRole::JUBAN_PRESIDENT, 'is_active' => true]);
    withToken($president->createToken('p')->plainTextToken)
        ->postJson('/api/_test/policies/juban-transactions')
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();

    // Convention editor cannot create documents (super_admin only)
    $editor = User::factory()->create(['role' => UserRole::CONVENTION_EDITOR, 'is_active' => true]);
    withToken($editor->createToken('e')->plainTextToken)
        ->postJson('/api/_test/policies/documents')
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();

    // Minister cannot create other ministers
    $churchA = Church::factory()->create();
    $churchB = Church::factory()->create();
    $minister = User::factory()->create([
        'role' => UserRole::MINISTER,
        'church_id' => $churchA->id,
        'is_active' => true,
    ]);
    $ministerToken = $minister->createToken('m')->plainTextToken;

    withToken($ministerToken)
        ->postJson('/api/_test/policies/ministers')
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();

    // Minister can update own church, but cannot update another church
    withToken($ministerToken)
        ->putJson("/api/_test/policies/churches/{$churchA->id}")
        ->assertOk();

    Auth::forgetGuards();

    withToken($ministerToken)
        ->putJson("/api/_test/policies/churches/{$churchB->id}")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();

    // Author cannot update another author's article
    $author1 = User::factory()->create(['role' => UserRole::AUTHOR, 'is_active' => true]);
    $author2 = User::factory()->create(['role' => UserRole::AUTHOR, 'is_active' => true]);
    $article = Article::factory()->create(['user_id' => $author1->id]);

    withToken($author2->createToken('a2')->plainTextToken)
        ->putJson("/api/_test/policies/articles/{$article->id}")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();

    // Church representative cannot update news from another church
    $rep1 = User::factory()->create([
        'role' => UserRole::CHURCH_REPRESENTATIVE,
        'church_id' => $churchA->id,
        'is_active' => true,
    ]);
    $rep2 = User::factory()->create([
        'role' => UserRole::CHURCH_REPRESENTATIVE,
        'church_id' => $churchB->id,
        'is_active' => true,
    ]);
    $news = News::factory()->create(['church_id' => $churchA->id, 'user_id' => $rep1->id]);

    withToken($rep2->createToken('r2')->plainTextToken)
        ->putJson("/api/_test/policies/news/{$news->id}")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');
});
