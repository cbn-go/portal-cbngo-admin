<?php

namespace Tests\Feature\Filament;

use App\Enums\UserRole;
use App\Filament\Pages\ManageSetebanContato;
use App\Models\SetebanContato;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ManageSetebanContatoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_rbac_allows_editor_and_super_admin_with_warning_banner_and_denies_other_roles(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $superAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->actingAs($editor)
            ->get('/admin/seteban/site/contato')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site')
            ->assertSee('Contato do SETEBAN')
            ->assertSee('e-mails de destino')
            ->assertSee('auditoria');

        $this->actingAs($superAdmin)
            ->get('/admin/seteban/site/contato')
            ->assertSuccessful();

        foreach ([UserRole::SETEBAN_SECRETARY, UserRole::CONVENTION_EDITOR, UserRole::MINISTER, UserRole::AUTHOR] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'can_access_seteban_site' => false,
                'is_active' => true,
            ]);

            $this->actingAs($user)
                ->get('/admin/seteban/site/contato')
                ->assertForbidden();
        }
    }

    public function test_saving_updates_singleton_records_audit_diff_and_bumps_version(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $contato = SetebanContato::current();
        $this->assertDatabaseCount('seteban_contato', 1);

        $this->actingAs($editor);
        $versionBefore = SetebanConteudoVersao::currentVersion();

        Livewire::test(ManageSetebanContato::class)
            ->fillForm([
                'whatsapp_e164' => '+5562991112222',
                'telefone_fixo' => '(62) 3284-2899',
                'email_secretaria' => 'atendimento@setebango.com.br',
                'email_inscricoes' => 'matriculas@setebango.com.br',
                'email_contato' => 'contato@setebango.com.br',
                'horario_atendimento' => 'Segunda a sexta, 14h–21h',
                'instagram_url' => 'https://www.instagram.com/seteban_go',
                'facebook_url' => 'https://www.facebook.com/setebango',
                'youtube_url' => 'https://www.youtube.com/@setebango',
                'portal_aluno_url' => 'https://setebango.edumax.net.br/adm/',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseCount('seteban_contato', 1);

        $contato->refresh();
        $this->assertSame('+5562991112222', $contato->whatsapp_e164);
        $this->assertSame('(62) 3284-2899', $contato->telefone_fixo);
        $this->assertSame('matriculas@setebango.com.br', $contato->email_inscricoes);
        $this->assertSame('https://www.youtube.com/@setebango', $contato->youtube_url);
        $this->assertSame($editor->id, $contato->updated_by);
        $this->assertSame($versionBefore + 1, SetebanConteudoVersao::currentVersion());

        $audit = SetebanConteudoAuditLog::query()
            ->where('recurso', 'seteban_contato')
            ->where('registro_id', 1)
            ->where('acao', 'updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($editor->id, $audit->user_id);
        $this->assertSame('secretaria@setebango.com.br', $audit->valores_anteriores['email_inscricoes'] ?? null);
        $this->assertSame('matriculas@setebango.com.br', $audit->valores_novos['email_inscricoes'] ?? null);
    }

    public function test_validations_reject_non_e164_whatsapp_invalid_emails_and_non_https_urls(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        SetebanContato::current();
        $this->actingAs($editor);

        Livewire::test(ManageSetebanContato::class)
            ->fillForm([
                'whatsapp_e164' => '(62) 98163-1570',
                'email_secretaria' => 'invalido',
                'email_inscricoes' => 'tambem-invalido',
                'email_contato' => 'sem-arroba',
                'instagram_url' => 'http://instagram.com/seteban_go',
                'facebook_url' => 'javascript:alert(1)',
                'youtube_url' => 'www.youtube.com/setebango',
                'portal_aluno_url' => 'http://setebango.edumax.net.br/adm/',
            ])
            ->call('save')
            ->assertHasFormErrors([
                'whatsapp_e164',
                'email_secretaria',
                'email_inscricoes',
                'email_contato',
                'instagram_url',
                'facebook_url',
                'youtube_url',
                'portal_aluno_url',
            ]);

        // Validação também no Model direto (Eloquent)
        $contato = SetebanContato::current();

        try {
            $contato->update(['whatsapp_e164' => '62981631570']);
            $this->fail('Esperava ValidationException para WhatsApp sem formato E.164.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('whatsapp_e164', $e->errors());
        }

        try {
            $contato->update(['portal_aluno_url' => 'http://portal.seteban.local']);
            $this->fail('Esperava ValidationException para URL http://.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('portal_aluno_url', $e->errors());
        }
    }
}
