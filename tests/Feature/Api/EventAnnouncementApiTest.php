<?php

declare(strict_types=1);

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Enums\UserRole;
use App\Events\EventAnnouncementPublished;
use App\Models\EventAnnouncement;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withToken;

test('event management endpoints enforce authentication, active status, and RBAC (403 forbidden)', function (): void {
    getJson('/api/events')->assertUnauthorized();
    postJson('/api/events', [])->assertUnauthorized();

    $inactiveAdmin = User::factory()->create([
        'role' => UserRole::SUPER_ADMIN,
        'is_active' => false,
    ]);
    withToken($inactiveAdmin->createToken('web')->plainTextToken)
        ->getJson('/api/events')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    Auth::forgetGuards();

    $minister = User::factory()->create(['role' => UserRole::MINISTER, 'is_active' => true]);
    $ministerToken = $minister->createToken('web')->plainTextToken;

    $draft = EventAnnouncement::factory()->draft()->create();

    withToken($ministerToken)
        ->postJson('/api/events', [
            'kind' => 'announcement',
            'department' => 'ormiban',
            'title' => 'Tentativa sem permissão',
            'body' => 'Conteúdo',
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();
    withToken($ministerToken)
        ->patchJson("/api/events/{$draft->id}", ['title' => 'Alterado'])
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();
    withToken($ministerToken)
        ->postJson("/api/events/{$draft->id}/publish")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();
    withToken($ministerToken)
        ->postJson("/api/events/{$draft->id}/archive")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();
    withToken($ministerToken)
        ->deleteJson("/api/events/{$draft->id}")
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');
});

test('authorized manager runs complete publication lifecycle (create draft, update, publish once with event, archive) and invalid transitions return 422', function (): void {
    Event::fake([EventAnnouncementPublished::class]);

    $editor = User::factory()->create([
        'role' => UserRole::CONVENTION_EDITOR,
        'is_active' => true,
    ]);
    $token = $editor->createToken('web')->plainTextToken;

    // 1. Create event in draft
    $createRes = withToken($token)
        ->postJson('/api/events', [
            'kind' => 'event',
            'department' => 'convencao',
            'title' => 'Assembleia Geral 2026',
            'summary' => 'Convocação oficial das igrejas filiadas.',
            'body' => 'Detalhes completos da assembleia geral.',
            'location' => 'Goiânia - GO',
            'action_url' => 'https://cbngo.org.br/assembleia',
            'action_label' => 'Inscrever-se',
            'starts_at' => '2026-12-20T14:00:00Z',
            'ends_at' => '2026-12-20T18:00:00Z',
            'audience_roles' => ['minister'],
            'audience_departments' => ['ormiban'],
            'is_public' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('event.status', 'draft')
        ->assertJsonPath('event.kind', 'event')
        ->assertJsonPath('event.department', 'convencao')
        ->assertJsonPath('event.slug', 'assembleia-geral-2026')
        ->assertJsonPath('event.published_at', null)
        ->assertJsonPath('event.is_public', true);

    $eventId = (int) $createRes->json('event.id');
    expect($createRes->json('event.uuid'))->toBeString();
    expect($createRes->json('event.uuid'))->not->toBeEmpty();

    // Duplicate title creates unique disambiguated slug
    Auth::forgetGuards();
    $secondDraft = withToken($token)
        ->postJson('/api/events', [
            'kind' => 'announcement',
            'department' => 'convencao',
            'title' => 'Assembleia Geral 2026',
            'body' => 'Segundo comunicado com mesmo título.',
        ])
        ->assertCreated()
        ->assertJsonPath('event.slug', 'assembleia-geral-2026-2');

    // Draft can be deleted by manager
    Auth::forgetGuards();
    withToken($token)
        ->deleteJson('/api/events/'.$secondDraft->json('event.id'))
        ->assertNoContent();
    expect(EventAnnouncement::query()->find($secondDraft->json('event.id')))->toBeNull();

    // 2. Update draft
    Auth::forgetGuards();
    withToken($token)
        ->patchJson("/api/events/{$eventId}", [
            'location' => 'Auditório CBN-GO, Goiânia',
        ])
        ->assertOk()
        ->assertJsonPath('event.location', 'Auditório CBN-GO, Goiânia');

    Event::assertNotDispatched(EventAnnouncementPublished::class);

    // 3. Publish draft -> dispatches EventAnnouncementPublished once
    Auth::forgetGuards();
    $publishRes = withToken($token)
        ->postJson("/api/events/{$eventId}/publish")
        ->assertOk()
        ->assertJsonPath('event.status', 'published');

    expect($publishRes->json('event.published_at'))->toBeString();
    Event::assertDispatchedTimes(EventAnnouncementPublished::class, 1);

    // 4. Re-publishing already published item returns 422 without re-dispatching
    Auth::forgetGuards();
    withToken($token)
        ->postJson("/api/events/{$eventId}/publish")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_status_transition');

    Event::assertDispatchedTimes(EventAnnouncementPublished::class, 1);

    // Deleting a published item is blocked with 422
    Auth::forgetGuards();
    withToken($token)
        ->deleteJson("/api/events/{$eventId}")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_status_transition');

    // 5. Archive published item
    Auth::forgetGuards();
    $archiveRes = withToken($token)
        ->postJson("/api/events/{$eventId}/archive")
        ->assertOk()
        ->assertJsonPath('event.status', 'archived');

    expect($archiveRes->json('event.archived_at'))->toBeString();

    // Archived item cannot be edited, published, archived again, or deleted
    Auth::forgetGuards();
    withToken($token)
        ->patchJson("/api/events/{$eventId}", ['title' => 'Tentar editar'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_status_transition');

    Auth::forgetGuards();
    withToken($token)
        ->postJson("/api/events/{$eventId}/publish")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_status_transition');

    Auth::forgetGuards();
    withToken($token)
        ->postJson("/api/events/{$eventId}/archive")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_status_transition');

    Auth::forgetGuards();
    withToken($token)
        ->deleteJson("/api/events/{$eventId}")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_status_transition');
});

test('POST /api/events validates event dates, audience enums, and safe action_url', function (): void {
    $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN, 'is_active' => true]);
    $token = $admin->createToken('web')->plainTextToken;

    // kind=event without starts_at fails
    withToken($token)
        ->postJson('/api/events', [
            'kind' => 'event',
            'department' => 'convencao',
            'title' => 'Evento sem data',
            'body' => 'Corpo',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['starts_at']);

    // ends_at before starts_at fails
    Auth::forgetGuards();
    withToken($token)
        ->postJson('/api/events', [
            'kind' => 'event',
            'department' => 'convencao',
            'title' => 'Datas invertidas',
            'body' => 'Corpo',
            'starts_at' => '2026-12-20T18:00:00Z',
            'ends_at' => '2026-12-20T14:00:00Z',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ends_at']);

    // Invalid audience values and unsafe javascript: URL fail
    Auth::forgetGuards();
    withToken($token)
        ->postJson('/api/events', [
            'kind' => 'announcement',
            'department' => 'convencao',
            'title' => 'Audiência inválida',
            'body' => 'Corpo',
            'action_url' => 'javascript:alert(1)',
            'audience_roles' => ['papel_inexistente'],
            'audience_departments' => ['depto_inexistente'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['action_url', 'audience_roles.0', 'audience_departments.0']);
});

test('GET /api/events and GET /api/events/{event} strictly filter published items by role, department, and SETEBAN flags without leaking drafts', function (): void {
    $general = EventAnnouncement::factory()->published()->create([
        'title' => 'Comunicado Geral',
        'kind' => EventAnnouncementKind::ANNOUNCEMENT,
        'department' => EventAnnouncementDepartment::CONVENCAO,
        'audience_roles' => [],
        'audience_departments' => [],
    ]);
    $ormibanOnly = EventAnnouncement::factory()->published()->create([
        'title' => 'Encontro ORMIBAN',
        'kind' => EventAnnouncementKind::EVENT,
        'department' => EventAnnouncementDepartment::ORMIBAN,
        'starts_at' => now()->addDays(10),
        'audience_roles' => [],
        'audience_departments' => ['ormiban'],
    ]);
    $fiscalOnly = EventAnnouncement::factory()->published()->create([
        'title' => 'Reunião Conselho Fiscal',
        'kind' => EventAnnouncementKind::EVENT,
        'department' => EventAnnouncementDepartment::CONSELHO_FISCAL,
        'starts_at' => now()->addDays(5),
        'audience_roles' => ['fiscal_council'],
        'audience_departments' => [],
    ]);
    $setebanOnly = EventAnnouncement::factory()->published()->create([
        'title' => 'Calendário SETEBAN',
        'kind' => EventAnnouncementKind::ANNOUNCEMENT,
        'department' => EventAnnouncementDepartment::SETEBAN,
        'audience_roles' => [],
        'audience_departments' => ['seteban'],
    ]);
    $draftOrmiban = EventAnnouncement::factory()->draft()->create([
        'title' => 'Rascunho ORMIBAN',
        'audience_departments' => ['ormiban'],
    ]);
    $archivedGeneral = EventAnnouncement::factory()->archived()->create([
        'title' => 'Arquivado Geral',
        'audience_roles' => [],
        'audience_departments' => [],
    ]);

    // Minister without SETEBAN flags sees general + ormibanOnly (never drafts, archived, fiscalOnly, or setebanOnly)
    $minister = User::factory()->create([
        'role' => UserRole::MINISTER,
        'is_active' => true,
        'can_access_seteban_inscricoes' => false,
        'can_access_seteban_site' => false,
    ]);
    $ministerToken = $minister->createToken('web')->plainTextToken;

    $ministerList = withToken($ministerToken)
        ->getJson('/api/events?status=all')
        ->assertOk();

    $ministerIds = collect($ministerList->json('data'))->pluck('id')->all();
    expect($ministerIds)->toContain($general->id, $ormibanOnly->id);
    expect($ministerIds)->not->toContain($fiscalOnly->id, $setebanOnly->id, $draftOrmiban->id, $archivedGeneral->id);

    Auth::forgetGuards();
    withToken($ministerToken)->getJson("/api/events/{$ormibanOnly->id}")->assertOk();

    Auth::forgetGuards();
    withToken($ministerToken)->getJson("/api/events/{$draftOrmiban->id}")->assertForbidden()->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();
    withToken($ministerToken)->getJson("/api/events/{$fiscalOnly->id}")->assertForbidden()->assertJsonPath('code', 'forbidden');

    Auth::forgetGuards();
    withToken($ministerToken)->getJson("/api/events/{$setebanOnly->id}")->assertForbidden()->assertJsonPath('code', 'forbidden');

    // Minister with SETEBAN flag sees setebanOnly too
    Auth::forgetGuards();
    $ministerSeteban = User::factory()->create([
        'role' => UserRole::MINISTER,
        'is_active' => true,
        'can_access_seteban_inscricoes' => true,
    ]);
    withToken($ministerSeteban->createToken('web')->plainTextToken)
        ->getJson("/api/events/{$setebanOnly->id}")
        ->assertOk();

    // Fiscal council sees general + fiscalOnly (not ormibanOnly)
    Auth::forgetGuards();
    $fiscal = User::factory()->create(['role' => UserRole::FISCAL_COUNCIL, 'is_active' => true]);
    $fiscalToken = $fiscal->createToken('web')->plainTextToken;

    $fiscalList = withToken($fiscalToken)->getJson('/api/events')->assertOk();
    $fiscalIds = collect($fiscalList->json('data'))->pluck('id')->all();
    expect($fiscalIds)->toContain($general->id, $fiscalOnly->id);
    expect($fiscalIds)->not->toContain($ormibanOnly->id, $draftOrmiban->id);

    // Manager sees drafts when filtering ?status=draft and filters by kind/upcoming/q
    Auth::forgetGuards();
    $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN, 'is_active' => true]);
    $adminToken = $admin->createToken('web')->plainTextToken;

    withToken($adminToken)
        ->getJson('/api/events?status=draft')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $draftOrmiban->id);

    Auth::forgetGuards();
    withToken($adminToken)
        ->getJson('/api/events?kind=event&upcoming=1&q=ORMIBAN')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ormibanOnly->id);
});

test('public endpoints expose only published public events without leaking internal audience metadata or drafts', function (): void {
    $publicEvent = EventAnnouncement::factory()->published()->create([
        'title' => 'Congresso Estadual CBN-GO',
        'slug' => 'congresso-estadual-cbngo',
        'is_public' => true,
        'audience_roles' => ['minister'],
    ]);
    $privatePublished = EventAnnouncement::factory()->published()->create([
        'title' => 'Circular Interna Diretoria',
        'slug' => 'circular-interna-diretoria',
        'is_public' => false,
    ]);
    $publicDraft = EventAnnouncement::factory()->draft()->create([
        'title' => 'Rascunho Público',
        'slug' => 'rascunho-publico',
        'is_public' => true,
    ]);
    $publicArchived = EventAnnouncement::factory()->archived()->create([
        'title' => 'Evento Encerrado',
        'slug' => 'evento-encerrado',
        'is_public' => true,
    ]);

    getJson('/api/public/events')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $publicEvent->id)
        ->assertJsonPath('data.0.slug', 'congresso-estadual-cbngo')
        ->assertJsonMissingPath('data.0.audience_roles')
        ->assertJsonMissingPath('data.0.audience_departments');

    getJson('/api/public/events/congresso-estadual-cbngo')
        ->assertOk()
        ->assertJsonPath('event.id', $publicEvent->id)
        ->assertJsonMissingPath('event.audience_roles');

    getJson("/api/public/events/{$privatePublished->slug}")->assertNotFound();
    getJson("/api/public/events/{$publicDraft->slug}")->assertNotFound();
    getJson("/api/public/events/{$publicArchived->slug}")->assertNotFound();
    getJson('/api/public/events/slug-inexistente')->assertNotFound();
});
