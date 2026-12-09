<?php

namespace Tests\Feature\Filament;

use App\Enums\SetebanUnidadeTipo;
use App\Enums\UserRole;
use App\Filament\Resources\SetebanInscricaoResource;
use App\Filament\Resources\SetebanUnidadeResource\Pages\CreateSetebanUnidade;
use App\Filament\Resources\SetebanUnidadeResource\Pages\EditSetebanUnidade;
use App\Filament\Resources\SetebanUnidadeResource\Pages\ListSetebanUnidades;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanInscricao;
use App\Models\SetebanUnidade;
use App\Models\User;
use Database\Seeders\SetebanUnidadeSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanUnidadeResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_rbac_allows_seteban_site_editor_and_super_admin_and_denies_other_roles(): void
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
            ->get('/admin/seteban/site/unidades')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site')
            ->assertSee('Unidades');

        $this->actingAs($superAdmin)
            ->get('/admin/seteban/site/unidades')
            ->assertSuccessful();

        foreach ([UserRole::SETEBAN_SECRETARY, UserRole::CONVENTION_EDITOR, UserRole::MINISTER, UserRole::AUTHOR] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'can_access_seteban_site' => false,
                'is_active' => true,
            ]);

            $this->actingAs($user)
                ->get('/admin/seteban/site/unidades')
                ->assertForbidden();
        }
    }

    public function test_editor_can_create_edit_and_upload_photo_while_slug_remains_immutable(): void
    {
        Storage::fake('seteban');

        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $this->actingAs($editor);

        $initialVersion = SetebanConteudoVersao::currentVersion();

        // 1. Criar unidade com foto válida (> 1600px -> redimensionada para 1600px)
        Livewire::test(CreateSetebanUnidade::class)
            ->fillForm([
                'nome' => 'Extensão Aparecida de Goiânia',
                'slug' => 'aparecida',
                'tipo' => SetebanUnidadeTipo::EXTENSAO->value,
                'igreja' => 'IBN Aparecida',
                'logradouro' => 'Av. Igualdade, nº 120',
                'bairro' => 'Setor Garavelo',
                'cidade' => 'Aparecida de Goiânia',
                'uf' => 'GO',
                'cep' => '74930-530',
                'direcao' => 'Pr. João Batista',
                'telefone' => '(62) 3288-1020',
                'whatsapp' => '(62) 99123-4567',
                'email' => 'aparecida@setebango.com.br',
                'foto_original' => UploadedFile::fake()->image('fachada-aparecida.jpg', 2400, 1200),
                'foto_alt' => 'Fachada da Extensão Aparecida de Goiânia',
                'ordem' => 10,
                'ativa' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $unidade = SetebanUnidade::query()->where('slug', 'aparecida')->first();
        $this->assertNotNull($unidade);
        $this->assertSame('Extensão Aparecida de Goiânia', $unidade->nome);
        $this->assertSame(SetebanUnidadeTipo::EXTENSAO, $unidade->tipo);
        $this->assertSame('GO', $unidade->uf);
        $this->assertSame('74930-530', $unidade->cep);
        $this->assertSame(1600, $unidade->foto_largura);
        $this->assertSame(800, $unidade->foto_altura);
        $this->assertSame($editor->id, $unidade->updated_by);
        $this->assertNotNull($unidade->foto_caminho);
        Storage::disk('seteban')->assertExists((string) $unidade->foto_caminho);

        $versionAfterCreate = SetebanConteudoVersao::currentVersion();
        $this->assertSame($initialVersion + 1, $versionAfterCreate);

        // 2. Editar unidade tentando alterar slug via Livewire -> slug permanece 'aparecida'
        Livewire::test(EditSetebanUnidade::class, ['record' => $unidade->getRouteKey()])
            ->assertFormFieldIsDisabled('slug')
            ->set('data.slug', 'slug-forjado')
            ->fillForm([
                'nome' => 'Extensão Aparecida — Nova Sede',
                'direcao' => 'Pr. Marcos Silva',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $unidade->refresh();
        $this->assertSame('aparecida', $unidade->slug);
        $this->assertSame('Extensão Aparecida — Nova Sede', $unidade->nome);
        $this->assertSame('Pr. Marcos Silva', $unidade->direcao);
        $this->assertSame($versionAfterCreate + 1, SetebanConteudoVersao::currentVersion());

        // 3. Tentativa direta via Eloquent também não altera o slug
        $unidade->update([
            'slug' => 'outro-slug',
            'bairro' => 'Centro',
        ]);

        $unidade->refresh();
        $this->assertSame('aparecida', $unidade->slug);
        $this->assertSame('Centro', $unidade->bairro);
    }

    public function test_validations_reject_invalid_uf_cep_email_duplicate_slug_and_photo_without_alt(): void
    {
        Storage::fake('seteban');

        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        SetebanUnidade::factory()->create([
            'slug' => 'sede',
            'nome' => 'Sede — Goiânia',
        ]);

        $this->actingAs($editor);

        // 1. UF inválida, CEP inválido, e-mail inválido, slug duplicado
        Livewire::test(CreateSetebanUnidade::class)
            ->fillForm([
                'nome' => 'Unidade Inválida',
                'slug' => 'sede',
                'tipo' => SetebanUnidadeTipo::EXTENSAO->value,
                'logradouro' => 'Rua 1',
                'cidade' => 'Goiânia',
                'uf' => 'XX',
                'cep' => '74045-01',
                'email' => 'email-invalido',
            ])
            ->call('create')
            ->assertHasFormErrors([
                'slug',
                'uf',
                'cep',
                'email',
            ]);

        // 2. Foto enviada sem texto alternativo é recusada
        Livewire::test(CreateSetebanUnidade::class)
            ->fillForm([
                'nome' => 'Extensão Jataí',
                'slug' => 'jatai',
                'tipo' => SetebanUnidadeTipo::EXTENSAO->value,
                'logradouro' => 'Av. Goiás, nº 500',
                'cidade' => 'Jataí',
                'uf' => 'GO',
                'cep' => '75800-000',
                'email' => 'jatai@setebango.com.br',
                'foto_original' => UploadedFile::fake()->image('jatai.jpg', 800, 600),
                'foto_alt' => '   ',
            ])
            ->call('create')
            ->assertHasFormErrors(['foto_alt']);

        $this->assertDatabaseMissing('seteban_unidades', ['slug' => 'jatai']);
    }

    public function test_inactive_unit_leaves_public_options_but_remains_visible_in_old_enrollments(): void
    {
        $this->seed(SetebanUnidadeSeeder::class);

        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $secretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'is_active' => true,
        ]);

        /** @var SetebanUnidade $anapolis */
        $anapolis = SetebanUnidade::query()->where('slug', 'anapolis')->firstOrFail();

        $inscricaoAntiga = SetebanInscricao::factory()->create([
            'nome' => 'Candidato de Anápolis',
            'unidade' => 'anapolis',
        ]);

        // Inativa a unidade Anápolis via formulário Filament
        $this->actingAs($editor);

        Livewire::test(EditSetebanUnidade::class, ['record' => $anapolis->getRouteKey()])
            ->fillForm([
                'ativa' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $anapolis->refresh();
        $this->assertFalse($anapolis->ativa);

        // Sai das opções públicas (site e formulário de matrícula)
        $ativas = SetebanUnidade::opcoesAtivas();
        $this->assertArrayNotHasKey('anapolis', $ativas);
        $this->assertArrayHasKey('sede', $ativas);
        $this->assertCount(4, SetebanUnidade::query()->ativas()->get());

        // Continua aparecendo normalmente nas pré-inscrições antigas (label, listagem e ficha)
        $this->assertSame('Extensão Anápolis', SetebanInscricao::unidadeLabel('anapolis'));
        $this->assertArrayHasKey('anapolis', SetebanInscricao::unidadeOptions());

        $this->actingAs($secretary)
            ->get('/admin/seteban/inscricoes')
            ->assertSuccessful()
            ->assertSee('Candidato de Anápolis')
            ->assertSee('Extensão Anápolis');

        $this->actingAs($secretary)
            ->get(SetebanInscricaoResource::getUrl('view', ['record' => $inscricaoAntiga], panel: 'admin'))
            ->assertSuccessful()
            ->assertSee('Candidato de Anápolis')
            ->assertSee('Extensão Anápolis');
    }

    public function test_editor_can_reorder_units_by_drag_and_drop_with_audit_and_version_bump(): void
    {
        $this->seed(SetebanUnidadeSeeder::class);

        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $this->actingAs($editor);

        $sede = SetebanUnidade::query()->where('slug', 'sede')->firstOrFail();
        $renovo = SetebanUnidade::query()->where('slug', 'renovo')->firstOrFail();
        $filadelfia = SetebanUnidade::query()->where('slug', 'filadelfia')->firstOrFail();
        $anapolis = SetebanUnidade::query()->where('slug', 'anapolis')->firstOrFail();
        $rioVerde = SetebanUnidade::query()->where('slug', 'rio-verde')->firstOrFail();

        $versionBefore = SetebanConteudoVersao::currentVersion();

        $newOrder = [
            (string) $rioVerde->id,
            (string) $sede->id,
            (string) $anapolis->id,
            (string) $renovo->id,
            (string) $filadelfia->id,
        ];

        Livewire::test(ListSetebanUnidades::class)
            ->call('reorderTable', $newOrder);

        $this->assertSame(
            ['rio-verde', 'sede', 'anapolis', 'renovo', 'filadelfia'],
            SetebanUnidade::query()->ordenadas()->pluck('slug')->all(),
        );

        $this->assertSame($editor->id, $rioVerde->fresh()?->updated_by);
        $this->assertSame($versionBefore + 1, SetebanConteudoVersao::currentVersion());

        $audit = SetebanConteudoAuditLog::query()
            ->where('recurso', 'seteban_unidades')
            ->where('acao', 'reordered')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($editor->id, $audit->user_id);
    }
}
