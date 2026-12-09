<?php

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\SetebanMidia;
use App\Models\User;
use App\Policies\SetebanMidiaPolicy;
use App\Policies\UserPolicy;
use App\Support\SetebanSitePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetebanSitePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seteban_site_editor_role_metadata_and_isolation(): void
    {
        $role = UserRole::SETEBAN_SITE_EDITOR;

        $this->assertSame('seteban_site_editor', $role->value);
        $this->assertSame('Editor do site SETEBAN', $role->getLabel());
        $this->assertTrue($role->isSetebanSiteEditor());
        $this->assertTrue($role->canManageSetebanSite());
        $this->assertFalse($role->hasAdminPanelAccess());
        $this->assertFalse($role->canViewSetebanInscricoes());
        $this->assertFalse($role->hasOrmibanPanelAccess());
        $this->assertFalse($role->hasPortalPanelAccess());
        $this->assertFalse($role->hasJubanPanelAccess());
        $this->assertFalse($role->hasFiscalCouncilPanelAccess());
    }

    public function test_editor_and_super_admin_have_all_per_resource_crud_permissions(): void
    {
        $midia = SetebanMidia::factory()->create();

        foreach ([UserRole::SETEBAN_SITE_EDITOR, UserRole::SUPER_ADMIN] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
            ]);

            foreach (SetebanSitePermissions::RESOURCES as $resource) {
                foreach (SetebanSitePermissions::ACTIONS as $action) {
                    $permission = SetebanSitePermissions::gateName($resource, $action);
                    $this->assertTrue(
                        $user->can($permission),
                        "Role {$role->value} deveria possuir permissão {$permission}."
                    );
                }
            }

            $this->assertTrue($user->can('viewAny', SetebanMidia::class));
            $this->assertTrue($user->can('view', $midia));
            $this->assertTrue($user->can('create', SetebanMidia::class));
            $this->assertTrue($user->can('update', $midia));
            $this->assertTrue($user->can('delete', $midia));
            $this->assertTrue($user->can('deleteAny', SetebanMidia::class));
        }
    }

    public function test_seteban_secretary_and_other_roles_do_not_gain_seteban_site_access_automatically(): void
    {
        $midia = SetebanMidia::factory()->create();

        $deniedRoles = [
            UserRole::SETEBAN_SECRETARY,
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
                'can_access_seteban_site' => false,
                'is_active' => true,
            ]);

            $this->assertFalse($user->canManageSetebanSite(), "Role {$role->value} não deveria gerenciar o site SETEBAN.");

            foreach (SetebanSitePermissions::all() as $permission) {
                $this->assertFalse($user->can($permission), "Role {$role->value} não deveria possuir {$permission}.");
            }

            $this->assertFalse($user->can('viewAny', SetebanMidia::class));
            $this->assertFalse($user->can('view', $midia));
            $this->assertFalse($user->can('create', SetebanMidia::class));
            $this->assertFalse($user->can('update', $midia));
            $this->assertFalse($user->can('delete', $midia));
            $this->assertFalse($user->can('deleteAny', SetebanMidia::class));
        }
    }

    public function test_seteban_site_editor_does_not_gain_inscricoes_access_automatically(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'can_access_seteban_inscricoes' => false,
            'is_active' => true,
        ]);

        $this->assertFalse($editor->canViewSetebanInscricoes());
        $this->assertFalse($editor->can('seteban_inscricoes.view'));
    }

    public function test_additional_capability_flag_grants_access_only_when_active(): void
    {
        $midia = SetebanMidia::factory()->create();

        $activeMinister = User::factory()->create([
            'role' => UserRole::MINISTER,
            'can_access_seteban_site' => true,
            'is_active' => true,
        ]);

        $this->assertTrue($activeMinister->canManageSetebanSite());
        $this->assertTrue($activeMinister->can('seteban_site.unidades.create'));
        $this->assertTrue($activeMinister->can('create', SetebanMidia::class));
        $this->assertTrue($activeMinister->can('delete', $midia));

        $inactiveEditor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => false,
        ]);

        $inactiveFlagged = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'can_access_seteban_site' => true,
            'is_active' => false,
        ]);

        $policy = new SetebanMidiaPolicy;

        foreach ([$inactiveEditor, $inactiveFlagged] as $inactive) {
            $this->assertFalse($inactive->canManageSetebanSite());
            $this->assertFalse($policy->before($inactive, 'viewAny'));
            $this->assertFalse($inactive->can('viewAny', SetebanMidia::class));
            $this->assertFalse($inactive->can('create', SetebanMidia::class));
            $this->assertFalse($inactive->can('seteban_site.midias.view'));
        }
    }

    public function test_only_super_admin_can_assign_seteban_site_editor_role(): void
    {
        $policy = new UserPolicy;

        $superAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $conventionEditor = User::factory()->create([
            'role' => UserRole::CONVENTION_EDITOR,
            'is_active' => true,
        ]);

        $this->assertTrue($policy->assignRole($superAdmin, UserRole::SETEBAN_SITE_EDITOR));
        $this->assertFalse($policy->assignRole($conventionEditor, UserRole::SETEBAN_SITE_EDITOR));
    }
}
