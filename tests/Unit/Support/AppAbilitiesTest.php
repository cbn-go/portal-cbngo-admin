<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use App\Support\AppAbilities;

function makeUserWithRole(UserRole $role, array $attributes = []): User
{
    return new User(array_merge([
        'name' => 'Usuário Teste',
        'email' => 'teste@cbngo.org.br',
        'role' => $role,
        'is_active' => true,
        'can_access_seteban_inscricoes' => false,
        'can_access_seteban_site' => false,
        'church_id' => null,
    ], $attributes));
}

test('inactive user receives no abilities even as super admin', function (): void {
    $user = makeUserWithRole(UserRole::SUPER_ADMIN, ['is_active' => false]);

    expect(AppAbilities::forUser($user))->toBe([]);
});

test('super admin receives all shell modules, panels, and domain abilities sorted uniquely', function (): void {
    $user = makeUserWithRole(UserRole::SUPER_ADMIN);
    $abilities = AppAbilities::forUser($user);

    $expected = [
        'juban:treasury.manage',
        'juban:treasury.view',
        'module:documentos',
        'module:eventos',
        'module:financeiro',
        'module:igrejas',
        'module:pastores',
        'module:site',
        'panel:admin',
        'panel:conselho-fiscal',
        'panel:juban',
        'panel:ormiban',
        'panel:portal',
        'seteban:inscricoes.view',
        'seteban:site.manage',
        'strategy:view',
    ];

    expect($abilities)->toBe($expected);
});

test('convention editor receives expected modules and domain abilities without super admin exclusive items', function (): void {
    $user = makeUserWithRole(UserRole::CONVENTION_EDITOR);
    $abilities = AppAbilities::forUser($user);

    expect($abilities)->toBe([
        'juban:treasury.manage',
        'juban:treasury.view',
        'module:eventos',
        'module:financeiro',
        'module:igrejas',
        'module:pastores',
        'module:site',
        'panel:admin',
        'panel:juban',
        'strategy:view',
    ]);
});

test('minister receives igrejas module, ormiban panel, and strategy view', function (): void {
    $user = makeUserWithRole(UserRole::MINISTER);

    expect(AppAbilities::forUser($user))->toBe([
        'module:igrejas',
        'panel:ormiban',
        'strategy:view',
    ]);
});

test('juban treasurer receives financeiro module, juban panel, and treasury view/manage', function (): void {
    $user = makeUserWithRole(UserRole::JUBAN_TREASURER);

    expect(AppAbilities::forUser($user))->toBe([
        'juban:treasury.manage',
        'juban:treasury.view',
        'module:financeiro',
        'panel:juban',
    ]);
});

test('juban president can view juban treasury but cannot manage it', function (): void {
    $user = makeUserWithRole(UserRole::JUBAN_PRESIDENT);

    expect(AppAbilities::forUser($user))->toBe([
        'juban:treasury.view',
        'module:financeiro',
        'panel:juban',
    ]);
});

test('fiscal council receives financeiro module and fiscal council panel only', function (): void {
    $user = makeUserWithRole(UserRole::FISCAL_COUNCIL);

    expect(AppAbilities::forUser($user))->toBe([
        'module:financeiro',
        'panel:conselho-fiscal',
    ]);
});

test('author receives site module and portal panel', function (): void {
    $user = makeUserWithRole(UserRole::AUTHOR);

    expect(AppAbilities::forUser($user))->toBe([
        'module:site',
        'panel:portal',
    ]);
});

test('church representative receives site module only when linked to a church', function (): void {
    $withChurch = makeUserWithRole(UserRole::CHURCH_REPRESENTATIVE, ['church_id' => 10]);
    $withoutChurch = makeUserWithRole(UserRole::CHURCH_REPRESENTATIVE, ['church_id' => null]);

    expect(AppAbilities::forUser($withChurch))->toBe([
        'module:site',
        'panel:portal',
    ]);

    expect(AppAbilities::forUser($withoutChurch))->toBe([
        'panel:portal',
    ]);
});

test('seteban roles and extra boolean flags grant seteban abilities properly', function (): void {
    $secretary = makeUserWithRole(UserRole::SETEBAN_SECRETARY);
    expect(AppAbilities::forUser($secretary))->toBe([
        'seteban:inscricoes.view',
    ]);

    $siteEditor = makeUserWithRole(UserRole::SETEBAN_SITE_EDITOR);
    expect(AppAbilities::forUser($siteEditor))->toBe([
        'module:site',
        'seteban:site.manage',
    ]);

    $editorWithFlags = makeUserWithRole(UserRole::CONVENTION_EDITOR, [
        'can_access_seteban_inscricoes' => true,
        'can_access_seteban_site' => true,
    ]);
    expect(AppAbilities::forUser($editorWithFlags))
        ->toContain('seteban:inscricoes.view')
        ->toContain('seteban:site.manage');
});
