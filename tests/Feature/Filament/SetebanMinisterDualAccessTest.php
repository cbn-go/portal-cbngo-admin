<?php

namespace Tests\Feature\Filament;

use App\Enums\UserRole;
use App\Filament\Resources\SetebanInscricaoResource;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Minister;
use App\Models\SetebanInscricao;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanMinisterDualAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_personas_panel_access_and_default_panel_url(): void
    {
        $adminPanel = Filament::getPanel('admin');
        $ormibanPanel = Filament::getPanel('ormiban');

        $pureMinister = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => false,
            'is_active' => true,
        ]);

        $pureSecretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'can_access_seteban_inscricoes' => false,
            'is_active' => true,
        ]);

        $ministerWithSeteban = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => true,
            'is_active' => true,
        ]);

        $inactiveMinisterWithSeteban = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => true,
            'is_active' => false,
        ]);

        // 1. Ministro puro
        $this->assertTrue($pureMinister->canAccessPanel($ormibanPanel));
        $this->assertFalse($pureMinister->canAccessPanel($adminPanel));
        $this->assertSame(url('/ormiban'), $pureMinister->getDefaultPanelUrl());

        // 2. Secretaria SETEBAN pura
        $this->assertFalse($pureSecretary->canAccessPanel($ormibanPanel));
        $this->assertTrue($pureSecretary->canAccessPanel($adminPanel));
        $this->assertSame(url('/admin/seteban/inscricoes'), $pureSecretary->getDefaultPanelUrl());

        // 3. Ministro + SETEBAN (caso Pr. Luccas)
        $this->assertTrue($ministerWithSeteban->canAccessPanel($ormibanPanel));
        $this->assertTrue($ministerWithSeteban->canAccessPanel($adminPanel));
        $this->assertSame(url('/ormiban'), $ministerWithSeteban->getDefaultPanelUrl());

        // 4. Inativo com flag bloqueado em ambos
        $this->assertFalse($inactiveMinisterWithSeteban->canAccessPanel($ormibanPanel));
        $this->assertFalse($inactiveMinisterWithSeteban->canAccessPanel($adminPanel));
    }

    public function test_minister_with_seteban_access_uses_both_ormiban_and_seteban_while_isolated_in_admin(): void
    {
        $ministerUser = User::factory()->create([
            'name' => 'Pr. Luccas Meireles',
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => true,
            'is_active' => true,
            'must_set_password' => false,
        ]);

        Minister::factory()->create([
            'user_id' => $ministerUser->id,
            'name' => 'Luccas Meireles',
        ]);

        $inscricao = SetebanInscricao::factory()->create([
            'nome' => 'Candidato Dual Access',
        ]);

        // 1. Acessa painel Ormiban normalmente e vê atalho para Inscrições SETEBAN
        $this->actingAs($ministerUser)
            ->get('/ormiban')
            ->assertSuccessful()
            ->assertSee('Inscrições SETEBAN');

        $this->actingAs($ministerUser)
            ->get('/ormiban/estrategia')
            ->assertSuccessful();

        // 2. Acessa listagem e ficha SETEBAN em /admin/seteban/inscricoes
        $this->actingAs($ministerUser)
            ->get('/admin/seteban/inscricoes')
            ->assertSuccessful()
            ->assertSee('Candidato Dual Access')
            ->assertSee('LGPD');

        $viewUrl = SetebanInscricaoResource::getUrl('view', ['record' => $inscricao], panel: 'admin');

        $this->actingAs($ministerUser)
            ->get($viewUrl)
            ->assertSuccessful()
            ->assertSee('Candidato Dual Access');

        // 3. Auditoria LGPD gravada normalmente para ministro + SETEBAN
        $this->assertDatabaseHas('seteban_inscricao_access_logs', [
            'inscricao_id' => $inscricao->id,
            'user_id' => $ministerUser->id,
        ]);

        // 4. /admin redireciona para /admin/seteban/inscricoes
        $this->actingAs($ministerUser)
            ->get('/admin')
            ->assertRedirect(SetebanInscricaoResource::getUrl('index', panel: 'admin'));

        // 5. Demais rotas do /admin continuam estritamente bloqueadas (403) — inclusive recursos compartilhados com Ormiban!
        $forbiddenAdminRoutes = [
            '/admin/churches',
            '/admin/social-projects',
            '/admin/estrategia',
            '/admin/estrategia/municipios',
            '/admin/users',
            '/admin/ministers',
            '/admin/articles',
            '/admin/news',
            '/admin/institutional-settings',
        ];

        foreach ($forbiddenAdminRoutes as $route) {
            $this->actingAs($ministerUser)
                ->get($route)
                ->assertForbidden();
        }
    }

    public function test_pure_minister_without_seteban_flag_receives_403_on_seteban_routes(): void
    {
        $ministerUser = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => false,
            'is_active' => true,
            'must_set_password' => false,
        ]);

        Minister::factory()->create([
            'user_id' => $ministerUser->id,
        ]);

        $inscricao = SetebanInscricao::factory()->create();
        $viewUrl = SetebanInscricaoResource::getUrl('view', ['record' => $inscricao], panel: 'admin');

        $this->actingAs($ministerUser)
            ->get('/ormiban')
            ->assertSuccessful()
            ->assertDontSee('Inscrições SETEBAN');

        $this->actingAs($ministerUser)
            ->get('/admin/seteban/inscricoes')
            ->assertForbidden();

        $this->actingAs($ministerUser)
            ->get($viewUrl)
            ->assertForbidden();

        $this->assertDatabaseCount('seteban_inscricao_access_logs', 0);
    }

    public function test_pure_seteban_secretary_stays_isolated_and_cannot_access_ormiban(): void
    {
        $secretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'can_access_seteban_inscricoes' => false,
            'is_active' => true,
        ]);

        $this->actingAs($secretary)
            ->get('/admin/seteban/inscricoes')
            ->assertSuccessful();

        $this->actingAs($secretary)
            ->get('/ormiban')
            ->assertForbidden();

        $this->actingAs($secretary)
            ->get('/admin/churches')
            ->assertForbidden();
    }

    public function test_super_admin_can_toggle_seteban_access_keeping_minister_role_and_editor_cannot(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $superAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $editor = User::factory()->create([
            'role' => UserRole::CONVENTION_EDITOR,
            'is_active' => true,
        ]);

        $luccas = User::factory()->create([
            'name' => 'Pr. Luccas Meireles',
            'email' => 'luccas.teste@example.com',
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => false,
            'is_active' => true,
        ]);

        // SuperAdmin marca acesso SETEBAN mantendo role = minister
        $this->actingAs($superAdmin);

        Livewire::test(EditUser::class, ['record' => $luccas->getRouteKey()])
            ->assertFormFieldIsVisible('can_access_seteban_inscricoes')
            ->fillForm([
                'can_access_seteban_inscricoes' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $luccas->refresh();
        $this->assertSame(UserRole::MINISTER, $luccas->role);
        $this->assertTrue($luccas->can_access_seteban_inscricoes);

        // SuperAdmin desmarca mantendo role = minister
        Livewire::test(EditUser::class, ['record' => $luccas->getRouteKey()])
            ->fillForm([
                'can_access_seteban_inscricoes' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $luccas->refresh();
        $this->assertSame(UserRole::MINISTER, $luccas->role);
        $this->assertFalse($luccas->can_access_seteban_inscricoes);

        // Convention Editor não vê nem consegue ativar o campo
        $this->actingAs($editor);

        Livewire::test(EditUser::class, ['record' => $luccas->getRouteKey()])
            ->assertFormFieldIsHidden('can_access_seteban_inscricoes')
            ->set('data.can_access_seteban_inscricoes', true)
            ->call('save')
            ->assertHasNoFormErrors();

        $luccas->refresh();
        $this->assertSame(UserRole::MINISTER, $luccas->role);
        $this->assertFalse($luccas->can_access_seteban_inscricoes);
    }
}
