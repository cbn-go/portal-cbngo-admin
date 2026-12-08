<?php

namespace Tests\Feature\Filament;

use App\Enums\UserRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\SetebanInscricaoResource;
use App\Models\SetebanInscricao;
use App\Models\SetebanInscricaoAccessLog;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetebanRbacAndLgpdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_seteban_secretary_can_access_list_and_view_and_sees_lgpd_notice(): void
    {
        $secretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'is_active' => true,
        ]);

        $inscricao = SetebanInscricao::factory()->create([
            'nome' => 'Ana Paula da Silva',
        ]);

        $this->assertSame(12, config('seteban.lgpd.retention_months'));
        $this->assertSame('Secretaria SETEBAN', UserRole::SETEBAN_SECRETARY->getLabel());
        $this->assertSame(url('/admin/seteban/inscricoes'), $secretary->getDefaultPanelUrl());
        $this->assertSame('admin', $secretary->panelForPasswordReset()?->getId());

        $listResponse = $this->actingAs($secretary)
            ->get('/admin/seteban/inscricoes');

        $listResponse->assertSuccessful()
            ->assertSee('Inscrições SETEBAN')
            ->assertSee('Ana Paula da Silva')
            ->assertSee('LGPD')
            ->assertSee('contato de matrícula');

        $viewResponse = $this->actingAs($secretary)
            ->get(SetebanInscricaoResource::getUrl('view', ['record' => $inscricao]));

        $viewResponse->assertSuccessful()
            ->assertSee('Ana Paula da Silva')
            ->assertSee('LGPD')
            ->assertSee('contato de matrícula');
    }

    public function test_seteban_secretary_is_redirected_from_dashboard_and_isolated_from_other_modules(): void
    {
        $secretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'is_active' => true,
        ]);

        $this->actingAs($secretary);
        $this->assertFalse(Dashboard::shouldRegisterNavigation());

        $this->get('/admin')
            ->assertRedirect(SetebanInscricaoResource::getUrl('index', panel: 'admin'));

        $forbiddenRoutes = [
            '/admin/users',
            '/admin/churches',
            '/admin/ministers',
            '/admin/articles',
            '/admin/news',
            '/admin/estrategia/municipios',
            '/admin/institutional-settings',
            '/portal',
            '/ormiban',
            '/juban',
            '/conselho-fiscal',
        ];

        foreach ($forbiddenRoutes as $route) {
            $this->actingAs($secretary)
                ->get($route)
                ->assertForbidden();
        }
    }

    public function test_users_without_seteban_role_receive_403_on_list_and_view(): void
    {
        $inscricao = SetebanInscricao::factory()->create();
        $viewUrl = SetebanInscricaoResource::getUrl('view', ['record' => $inscricao]);

        $unauthorizedRoles = [
            UserRole::CONVENTION_EDITOR,
            UserRole::AUTHOR,
            UserRole::CHURCH_REPRESENTATIVE,
            UserRole::MINISTER,
            UserRole::JUBAN_TREASURER,
            UserRole::JUBAN_PRESIDENT,
            UserRole::FISCAL_COUNCIL,
        ];

        foreach ($unauthorizedRoles as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
            ]);

            $this->actingAs($user)->get('/admin/seteban/inscricoes')->assertForbidden();
            $this->actingAs($user)->get($viewUrl)->assertForbidden();
        }

        $inactiveSecretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'is_active' => false,
        ]);

        $this->actingAs($inactiveSecretary)->get('/admin/seteban/inscricoes')->assertForbidden();
        $this->actingAs($inactiveSecretary)->get($viewUrl)->assertForbidden();

        // Nenhuma tentativa bloqueada gerou registro de auditoria
        $this->assertDatabaseCount('seteban_inscricao_access_logs', 0);
    }

    public function test_opening_detail_page_records_access_audit_log_with_truncated_user_agent(): void
    {
        $secretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'is_active' => true,
        ]);

        $superAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $inscricao = SetebanInscricao::factory()->create();
        $viewUrl = SetebanInscricaoResource::getUrl('view', ['record' => $inscricao]);
        $longUserAgent = str_repeat('Mozilla/5.0 ', 40);

        $this->actingAs($secretary)
            ->withServerVariables(['REMOTE_ADDR' => '177.20.10.5'])
            ->withHeader('User-Agent', $longUserAgent)
            ->get($viewUrl)
            ->assertSuccessful();

        $this->actingAs($superAdmin)
            ->withServerVariables(['REMOTE_ADDR' => '177.20.10.6'])
            ->withHeader('User-Agent', 'PortalTestAgent/1.0')
            ->get($viewUrl)
            ->assertSuccessful();

        $this->assertDatabaseCount('seteban_inscricao_access_logs', 2);

        $secretaryLog = SetebanInscricaoAccessLog::query()
            ->where('inscricao_id', $inscricao->id)
            ->where('user_id', $secretary->id)
            ->first();

        $this->assertNotNull($secretaryLog);
        $this->assertSame('177.20.10.5', $secretaryLog->ip);
        $this->assertNotNull($secretaryLog->user_agent);
        $this->assertLessThanOrEqual(255, strlen($secretaryLog->user_agent));
        $this->assertNotNull($secretaryLog->accessed_at);

        $adminLog = SetebanInscricaoAccessLog::query()
            ->where('inscricao_id', $inscricao->id)
            ->where('user_id', $superAdmin->id)
            ->first();

        $this->assertNotNull($adminLog);
        $this->assertSame('177.20.10.6', $adminLog->ip);
        $this->assertSame('PortalTestAgent/1.0', $adminLog->user_agent);
        $this->assertCount(2, $inscricao->accessLogs()->get());
    }
}
