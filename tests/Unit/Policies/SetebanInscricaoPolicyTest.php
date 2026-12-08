<?php

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\SetebanInscricao;
use App\Models\User;
use App\Policies\SetebanInscricaoPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetebanInscricaoPolicyTest extends TestCase
{
    use RefreshDatabase;

    private SetebanInscricaoPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new SetebanInscricaoPolicy;
    }

    public function test_super_admin_can_only_view_and_never_write(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);
        $inscricao = SetebanInscricao::factory()->create();

        $this->assertTrue($admin->can('seteban_inscricoes.view'));
        $this->assertTrue($admin->can('viewAny', SetebanInscricao::class));
        $this->assertTrue($admin->can('view', $inscricao));

        $this->assertFalse($admin->can('create', SetebanInscricao::class));
        $this->assertFalse($admin->can('update', $inscricao));
        $this->assertFalse($admin->can('delete', $inscricao));
        $this->assertFalse($admin->can('deleteAny', SetebanInscricao::class));

        $this->assertFalse($this->policy->create($admin));
        $this->assertFalse($this->policy->update($admin, $inscricao));
        $this->assertFalse($this->policy->delete($admin, $inscricao));
        $this->assertFalse($this->policy->deleteAny($admin));
    }

    public function test_seteban_secretary_can_only_view_and_never_write(): void
    {
        $secretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'is_active' => true,
        ]);
        $inscricao = SetebanInscricao::factory()->create();

        $this->assertTrue($secretary->can('seteban_inscricoes.view'));
        $this->assertTrue($secretary->can('viewAny', SetebanInscricao::class));
        $this->assertTrue($secretary->can('view', $inscricao));

        $this->assertFalse($secretary->can('create', SetebanInscricao::class));
        $this->assertFalse($secretary->can('update', $inscricao));
        $this->assertFalse($secretary->can('delete', $inscricao));
        $this->assertFalse($secretary->can('deleteAny', SetebanInscricao::class));
    }

    public function test_minister_with_seteban_access_can_view_and_never_write(): void
    {
        $inscricao = SetebanInscricao::factory()->create();

        $ministerWithSeteban = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => true,
            'is_active' => true,
        ]);

        $this->assertTrue($ministerWithSeteban->can('seteban_inscricoes.view'));
        $this->assertTrue($ministerWithSeteban->can('viewAny', SetebanInscricao::class));
        $this->assertTrue($ministerWithSeteban->can('view', $inscricao));
        $this->assertFalse($ministerWithSeteban->can('create', SetebanInscricao::class));
        $this->assertFalse($ministerWithSeteban->can('update', $inscricao));
        $this->assertFalse($ministerWithSeteban->can('delete', $inscricao));
        $this->assertFalse($ministerWithSeteban->can('deleteAny', SetebanInscricao::class));

        $ministerWithoutSeteban = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => false,
            'is_active' => true,
        ]);

        $this->assertFalse($ministerWithoutSeteban->can('seteban_inscricoes.view'));
        $this->assertFalse($ministerWithoutSeteban->can('viewAny', SetebanInscricao::class));
        $this->assertFalse($ministerWithoutSeteban->can('view', $inscricao));

        $inactiveMinisterWithSeteban = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_inscricoes' => true,
            'is_active' => false,
        ]);

        $this->assertFalse($inactiveMinisterWithSeteban->can('seteban_inscricoes.view'));
        $this->assertFalse($inactiveMinisterWithSeteban->can('viewAny', SetebanInscricao::class));
        $this->assertFalse($inactiveMinisterWithSeteban->can('view', $inscricao));
    }

    public function test_other_roles_are_denied_all_actions(): void
    {
        $inscricao = SetebanInscricao::factory()->create();

        $deniedRoles = [
            UserRole::CONVENTION_EDITOR,
            UserRole::AUTHOR,
            UserRole::CHURCH_REPRESENTATIVE,
            UserRole::MINISTER,
            UserRole::JUBAN_TREASURER,
            UserRole::JUBAN_PRESIDENT,
            UserRole::FISCAL_COUNCIL,
        ];

        foreach ($deniedRoles as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
            ]);

            $this->assertFalse($user->can('seteban_inscricoes.view'), "Role {$role->value} não deveria ter seteban_inscricoes.view.");
            $this->assertFalse($user->can('viewAny', SetebanInscricao::class), "Role {$role->value} não deveria ver listagem.");
            $this->assertFalse($user->can('view', $inscricao), "Role {$role->value} não deveria ver ficha.");
            $this->assertFalse($user->can('create', SetebanInscricao::class));
            $this->assertFalse($user->can('update', $inscricao));
            $this->assertFalse($user->can('delete', $inscricao));
            $this->assertFalse($user->can('deleteAny', SetebanInscricao::class));
        }
    }

    public function test_inactive_super_admin_is_denied_via_before_hook(): void
    {
        $inactiveAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => false,
        ]);
        $inscricao = SetebanInscricao::factory()->create();

        $this->assertFalse($inactiveAdmin->can('seteban_inscricoes.view'));
        $this->assertFalse($inactiveAdmin->can('viewAny', SetebanInscricao::class));
        $this->assertFalse($inactiveAdmin->can('view', $inscricao));
        $this->assertFalse($inactiveAdmin->can('create', SetebanInscricao::class));
        $this->assertFalse($inactiveAdmin->can('update', $inscricao));
        $this->assertFalse($inactiveAdmin->can('delete', $inscricao));

        $inactiveSecretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'is_active' => false,
        ]);

        $this->assertFalse($inactiveSecretary->can('seteban_inscricoes.view'));
        $this->assertFalse($inactiveSecretary->can('viewAny', SetebanInscricao::class));
        $this->assertFalse($inactiveSecretary->can('view', $inscricao));
    }
}
