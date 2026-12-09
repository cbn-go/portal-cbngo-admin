<?php

namespace Tests\Feature\Filament;

use App\Enums\UserRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\SetebanMidiaResource;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Minister;
use App\Models\SetebanInscricao;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanSiteNavigationAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_seteban_site_editor_sees_navigation_group_and_is_isolated_from_other_modules(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $this->assertTrue($editor->canAccessPanel(Filament::getPanel('admin')));
        $this->assertSame(url('/admin/seteban/site/midias'), $editor->getDefaultPanelUrl());
        $this->assertSame('admin', $editor->panelForPasswordReset()?->getId());

        $this->actingAs($editor);
        $this->assertFalse(Dashboard::shouldRegisterNavigation());

        // /admin redireciona para o módulo inicial do site SETEBAN
        $this->get('/admin')
            ->assertRedirect(SetebanMidiaResource::getUrl('index', panel: 'admin'));

        // Acessa o módulo e vê o grupo "SETEBAN — Site", sem ver "SETEBAN-GO" (inscrições) nem outros grupos
        $this->actingAs($editor)
            ->get('/admin/seteban/site/midias')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site')
            ->assertSee('Imagens do Site')
            ->assertDontSee('Inscrições SETEBAN');

        $inscricao = SetebanInscricao::factory()->create();

        $forbiddenRoutes = [
            '/admin/seteban/inscricoes',
            '/admin/seteban/inscricoes/'.$inscricao->id,
            '/admin/users',
            '/admin/churches',
            '/admin/ministers',
            '/admin/articles',
            '/admin/news',
            '/admin/social-projects',
            '/admin/estrategia',
            '/admin/estrategia/municipios',
            '/admin/institutional-settings',
            '/ormiban',
            '/portal',
            '/juban',
            '/conselho-fiscal',
        ];

        foreach ($forbiddenRoutes as $route) {
            $this->actingAs($editor)
                ->get($route)
                ->assertForbidden();
        }
    }

    public function test_other_roles_do_not_see_seteban_site_group_and_receive_403(): void
    {
        // Secretaria SETEBAN acessa /admin/seteban/inscricoes, mas NÃO vê o grupo "SETEBAN — Site"
        $secretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'can_access_seteban_site' => false,
            'is_active' => true,
        ]);

        $this->actingAs($secretary)
            ->get('/admin/seteban/inscricoes')
            ->assertSuccessful()
            ->assertDontSee('SETEBAN — Site')
            ->assertDontSee('Imagens do Site');

        $this->actingAs($secretary)
            ->get('/admin/seteban/site/midias')
            ->assertForbidden();

        // Editor da Convenção acessa /admin, mas NÃO vê o grupo "SETEBAN — Site" e recebe 403
        $conventionEditor = User::factory()->create([
            'role' => UserRole::CONVENTION_EDITOR,
            'can_access_seteban_site' => false,
            'is_active' => true,
        ]);

        $this->actingAs($conventionEditor)
            ->get('/admin')
            ->assertSuccessful()
            ->assertDontSee('SETEBAN — Site')
            ->assertDontSee('Imagens do Site');

        $this->actingAs($conventionEditor)
            ->get('/admin/seteban/site/midias')
            ->assertForbidden();

        // Demais perfis recebem 403
        $otherRoles = [
            UserRole::AUTHOR,
            UserRole::CHURCH_REPRESENTATIVE,
            UserRole::MINISTER,
            UserRole::JUBAN_TREASURER,
            UserRole::JUBAN_PRESIDENT,
            UserRole::FISCAL_COUNCIL,
        ];

        foreach ($otherRoles as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'can_access_seteban_site' => false,
                'is_active' => true,
            ]);

            $this->actingAs($user)
                ->get('/admin/seteban/site/midias')
                ->assertForbidden();
        }
    }

    public function test_super_admin_sees_group_and_controls_can_access_seteban_site_flag(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $conventionEditor = User::factory()->create([
            'role' => UserRole::CONVENTION_EDITOR,
            'is_active' => true,
        ]);

        $minister = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_site' => false,
            'is_active' => true,
            'must_set_password' => false,
        ]);

        Minister::factory()->create([
            'user_id' => $minister->id,
        ]);

        $this->actingAs($superAdmin)
            ->get('/admin/seteban/site/midias')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site')
            ->assertSee('Imagens do Site');

        // SuperAdmin concede acesso ao editor do site mantendo role = minister
        $this->actingAs($superAdmin);

        Livewire::test(EditUser::class, ['record' => $minister->getRouteKey()])
            ->assertFormFieldIsVisible('can_access_seteban_site')
            ->fillForm([
                'can_access_seteban_site' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $minister->refresh();
        $this->assertSame(UserRole::MINISTER, $minister->role);
        $this->assertTrue($minister->can_access_seteban_site);

        // Ministro com flag vê atalho no /ormiban, acessa /admin/seteban/site/midias e continua isolado no /admin
        $this->actingAs($minister)
            ->get('/ormiban')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site');

        $this->actingAs($minister)
            ->get('/admin/seteban/site/midias')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site');

        $this->actingAs($minister)
            ->get('/admin/churches')
            ->assertForbidden();

        // SuperAdmin revoga
        $this->actingAs($superAdmin);

        Livewire::test(EditUser::class, ['record' => $minister->getRouteKey()])
            ->fillForm([
                'can_access_seteban_site' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $minister->refresh();
        $this->assertFalse($minister->can_access_seteban_site);

        // Convention Editor não vê nem consegue forjar o toggle
        $this->actingAs($conventionEditor);

        Livewire::test(EditUser::class, ['record' => $minister->getRouteKey()])
            ->assertFormFieldIsHidden('can_access_seteban_site')
            ->set('data.can_access_seteban_site', true)
            ->call('save')
            ->assertHasNoFormErrors();

        $minister->refresh();
        $this->assertFalse($minister->can_access_seteban_site);
    }
}
