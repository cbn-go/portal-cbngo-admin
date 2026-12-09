<?php

namespace Tests\Feature\Filament;

use App\Enums\UserRole;
use App\Filament\Resources\SetebanCursoResource\Pages\EditSetebanCurso;
use App\Filament\Resources\SetebanValorResource\Pages\CreateSetebanValor;
use App\Filament\Resources\SetebanValorResource\Pages\EditSetebanValor;
use App\Filament\Resources\SetebanValorResource\Pages\ListSetebanValores;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanCurso;
use App\Models\SetebanUnidade;
use App\Models\SetebanValor;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanValorResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_rbac_allows_editor_and_super_admin_and_denies_other_roles(): void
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
            ->get('/admin/seteban/site/valores')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site')
            ->assertSee('Valores');

        $this->actingAs($superAdmin)
            ->get('/admin/seteban/site/valores')
            ->assertSuccessful();

        foreach ([UserRole::SETEBAN_SECRETARY, UserRole::CONVENTION_EDITOR, UserRole::MINISTER, UserRole::AUTHOR] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'can_access_seteban_site' => false,
                'is_active' => true,
            ]);

            $this->actingAs($user)
                ->get('/admin/seteban/site/valores')
                ->assertForbidden();
        }
    }

    public function test_editor_can_create_edit_filter_reorder_and_rejects_negative_currency_and_invalid_dates(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $curso1 = SetebanCurso::factory()->create(['nome' => 'Bacharel Livre em Teologia']);
        $curso2 = SetebanCurso::factory()->create(['nome' => 'Curso Livre de Missões']);
        $sede = SetebanUnidade::factory()->create(['slug' => 'sede', 'nome' => 'Sede — Goiânia']);

        $this->actingAs($editor);
        $initialVersion = SetebanConteudoVersao::currentVersion();

        // 1. Recusa valor negativo e vigência final antes da inicial no formulário Filament
        Livewire::test(CreateSetebanValor::class)
            ->fillForm([
                'curso_id' => $curso1->id,
                'unidade_id' => null,
                'descricao' => 'Mensalidade',
                'valor_reais' => '-150,00',
                'parcelas' => 12,
                'vigencia_inicio' => '2026-06-01',
                'vigencia_fim' => '2026-05-01',
            ])
            ->call('create')
            ->assertHasFormErrors(['valor_reais', 'vigencia_fim']);

        $this->assertDatabaseCount('seteban_valores', 0);

        // 2. Cria valor em reais (185,50 -> 18550 centavos)
        Livewire::test(CreateSetebanValor::class)
            ->fillForm([
                'curso_id' => $curso1->id,
                'unidade_id' => null,
                'descricao' => 'Mensalidade',
                'valor_reais' => '185,50',
                'parcelas' => 12,
                'observacao' => 'Pagamento até o dia 10',
                'vigencia_inicio' => '2026-01-01',
                'vigencia_fim' => null,
                'ordem' => 1,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        /** @var SetebanValor $valor1 */
        $valor1 = SetebanValor::query()->firstOrFail();
        $this->assertSame(18550, $valor1->valor_centavos);
        $this->assertSame('R$ 185,50', $valor1->valorFormatado());
        $this->assertSame(12, $valor1->parcelas);
        $this->assertSame($editor->id, $valor1->updated_by);
        $this->assertSame($initialVersion + 1, SetebanConteudoVersao::currentVersion());

        // 3. Edição preenche valor_reais formatado e atualiza corretamente
        Livewire::test(EditSetebanValor::class, ['record' => $valor1->getRouteKey()])
            ->assertFormSet([
                'valor_reais' => '185,50',
            ])
            ->fillForm([
                'valor_reais' => '199,90',
                'observacao' => 'Desconto para pastores',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $valor1->refresh();
        $this->assertSame(19990, $valor1->valor_centavos);
        $this->assertSame('Desconto para pastores', $valor1->observacao);

        // 4. Filtros por curso e por unidade (incluindo Geral) e reordenação
        $valor2 = SetebanValor::factory()->create([
            'curso_id' => $curso2->id,
            'unidade_id' => $sede->id,
            'descricao' => 'Matrícula',
            'valor_centavos' => 9000,
            'ordem' => 2,
        ]);

        Livewire::test(ListSetebanValores::class)
            ->assertCanSeeTableRecords([$valor1, $valor2])
            ->filterTable('curso_id', (string) $curso1->id)
            ->assertCanSeeTableRecords([$valor1])
            ->assertCanNotSeeTableRecords([$valor2])
            ->resetTableFilters()
            ->filterTable('unidade_id', (string) $sede->id)
            ->assertCanSeeTableRecords([$valor2])
            ->assertCanNotSeeTableRecords([$valor1]);

        $versionBeforeReorder = SetebanConteudoVersao::currentVersion();
        Livewire::test(ListSetebanValores::class)
            ->call('reorderTable', [(string) $valor2->id, (string) $valor1->id]);

        $valor1->refresh();
        $valor2->refresh();
        $this->assertSame(1, $valor2->ordem);
        $this->assertSame(2, $valor1->ordem);
        $this->assertSame($versionBeforeReorder + 1, SetebanConteudoVersao::currentVersion());

        // 5. Toggle "Exibir valores no site" no curso
        $this->assertFalse($curso1->exibir_valores_site);

        Livewire::test(EditSetebanCurso::class, ['record' => $curso1->getRouteKey()])
            ->fillForm(['exibir_valores_site' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($curso1->fresh()?->exibir_valores_site);
    }
}
