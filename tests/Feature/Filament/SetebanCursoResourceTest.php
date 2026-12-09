<?php

namespace Tests\Feature\Filament;

use App\Enums\SetebanDisciplinaTipo;
use App\Enums\UserRole;
use App\Filament\Resources\SetebanCursoResource;
use App\Filament\Resources\SetebanCursoResource\Pages\CreateSetebanCurso;
use App\Filament\Resources\SetebanCursoResource\Pages\EditSetebanCurso;
use App\Filament\Resources\SetebanCursoResource\Pages\ListSetebanCursos;
use App\Filament\Resources\SetebanCursoResource\RelationManagers\DisciplinasRelationManager;
use App\Filament\Resources\SetebanInscricaoResource;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanCurso;
use App\Models\SetebanDisciplina;
use App\Models\SetebanInscricao;
use App\Models\SetebanUnidade;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanCursoResourceTest extends TestCase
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
            ->get('/admin/seteban/site/cursos')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site')
            ->assertSee('Cursos');

        $this->actingAs($superAdmin)
            ->get('/admin/seteban/site/cursos')
            ->assertSuccessful();

        foreach ([UserRole::SETEBAN_SECRETARY, UserRole::CONVENTION_EDITOR, UserRole::MINISTER, UserRole::AUTHOR] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'can_access_seteban_site' => false,
                'is_active' => true,
            ]);

            $this->actingAs($user)
                ->get('/admin/seteban/site/cursos')
                ->assertForbidden();
        }

        // Nenhuma tela solta registrada para SetebanDisciplina
        foreach (Filament::getPanel('admin')->getResources() as $resourceClass) {
            $this->assertNotSame(SetebanDisciplina::class, $resourceClass::getModel());
        }
    }

    public function test_editor_can_create_edit_reorder_courses_and_slug_is_immutable(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $sede = SetebanUnidade::factory()->create(['slug' => 'sede', 'nome' => 'Sede — Goiânia']);
        $anapolis = SetebanUnidade::factory()->create(['slug' => 'anapolis', 'nome' => 'Extensão Anápolis']);

        $this->actingAs($editor);
        $initialVersion = SetebanConteudoVersao::currentVersion();

        Livewire::test(CreateSetebanCurso::class)
            ->fillForm([
                'nome' => 'Curso Médio em Teologia',
                'slug' => 'medio-em-teologia',
                'tipo' => 'Curso Livre',
                'modalidade' => 'Semipresencial',
                'duracao' => '2 anos (4 semestres)',
                'carga_horaria_total' => 1600,
                'objetivo' => 'Capacitar obreiros locais no ensino bíblico.',
                'publico' => ['Membros de igrejas locais', 'Professores de EBD'],
                'requisitos_admissao' => 'Ensino médio completo.',
                'inclui_projeto_final' => false,
                'unidades' => [$sede->id, $anapolis->id],
                'ordem' => 1,
                'ativo' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        /** @var SetebanCurso $curso */
        $curso = SetebanCurso::query()->where('slug', 'medio-em-teologia')->firstOrFail();
        $this->assertSame('Curso Médio em Teologia', $curso->nome);
        $this->assertSame(1600, $curso->carga_horaria_total);
        $this->assertSame([$sede->id, $anapolis->id], $curso->unidades()->pluck('seteban_unidades.id')->all());
        $this->assertSame($editor->id, $curso->updated_by);
        $this->assertGreaterThan($initialVersion, SetebanConteudoVersao::currentVersion());

        // Editar tentando forjar slug via Livewire e via Eloquent -> slug imutável
        Livewire::test(EditSetebanCurso::class, ['record' => $curso->getRouteKey()])
            ->assertFormFieldIsDisabled('slug')
            ->set('data.slug', 'slug-alterado')
            ->fillForm([
                'nome' => 'Curso Médio em Teologia Aplicada',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $curso->refresh();
        $this->assertSame('medio-em-teologia', $curso->slug);
        $this->assertSame('Curso Médio em Teologia Aplicada', $curso->nome);

        $curso->update(['slug' => 'outro-slug', 'duracao' => '3 anos']);
        $curso->refresh();
        $this->assertSame('medio-em-teologia', $curso->slug);
        $this->assertSame('3 anos', $curso->duracao);

        // Reordenação de cursos por arrastar
        $curso2 = SetebanCurso::factory()->create(['slug' => 'especializacao-missoes', 'ordem' => 2]);
        $versionBeforeReorder = SetebanConteudoVersao::currentVersion();

        Livewire::test(ListSetebanCursos::class)
            ->call('reorderTable', [(string) $curso2->id, (string) $curso->id]);

        $curso->refresh();
        $curso2->refresh();
        $this->assertSame(1, $curso2->ordem);
        $this->assertSame(2, $curso->ordem);
        $this->assertSame($versionBeforeReorder + 1, SetebanConteudoVersao::currentVersion());
    }

    public function test_disciplinas_relation_manager_supports_crud_reordering_and_calculated_workload_helper(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $curso = SetebanCurso::factory()->create([
            'slug' => 'bacharel-livre-em-teologia',
            'nome' => 'Bacharel Livre em Teologia',
            'carga_horaria_total' => null,
        ]);

        $this->assertContains(
            DisciplinasRelationManager::class,
            SetebanCursoResource::getRelations(),
        );

        $this->actingAs($editor);

        // 1. Cadastra duas disciplinas com carga horária
        Livewire::test(DisciplinasRelationManager::class, [
            'ownerRecord' => $curso,
            'pageClass' => EditSetebanCurso::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'semestre' => 1,
                'ordem' => 1,
                'nome' => 'Introdução ao Antigo Testamento',
                'tipo' => SetebanDisciplinaTipo::DISCIPLINA->value,
                'carga_horaria' => 60,
                'ementa' => 'Panorama dos livros do Antigo Testamento.',
            ])
            ->assertHasNoTableActionErrors()
            ->callTableAction(CreateAction::class, data: [
                'semestre' => 1,
                'ordem' => 2,
                'nome' => 'Hermenêutica Bíblica',
                'tipo' => SetebanDisciplinaTipo::DISCIPLINA->value,
                'carga_horaria' => 45,
                'ementa' => 'Princípios de interpretação bíblica.',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(105, $curso->cargaHorariaCalculada());
        $this->assertSame(105, $curso->cargaHorariaEfetiva());

        // Campo manual sobrescreve a carga efetiva, mas a soma calculada continua disponível como apoio
        $curso->update(['carga_horaria_total' => 3200]);
        $curso->refresh();
        $this->assertSame(105, $curso->cargaHorariaCalculada());
        $this->assertSame(3200, $curso->cargaHorariaEfetiva());

        // Tela de edição do curso exibe o apoio da soma calculada e o relation manager
        $this->actingAs($editor)
            ->get(SetebanCursoResource::getUrl('edit', ['record' => $curso], panel: 'admin'))
            ->assertSuccessful()
            ->assertSee('105 h')
            ->assertSee('Disciplinas (Grade Curricular)');

        /** @var SetebanDisciplina $disc1 */
        $disc1 = $curso->disciplinas()->where('ordem', 1)->firstOrFail();
        /** @var SetebanDisciplina $disc2 */
        $disc2 = $curso->disciplinas()->where('ordem', 2)->firstOrFail();

        // 2. Edita disciplina
        Livewire::test(DisciplinasRelationManager::class, [
            'ownerRecord' => $curso,
            'pageClass' => EditSetebanCurso::class,
        ])
            ->callTableAction(EditAction::class, $disc1, data: [
                'semestre' => 2,
                'ordem' => 1,
                'nome' => 'Introdução ao Antigo Testamento I',
                'tipo' => SetebanDisciplinaTipo::DISCIPLINA->value,
                'carga_horaria' => 80,
                'ementa' => 'Ementa atualizada.',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(125, $curso->cargaHorariaCalculada());

        // 3. Reordena disciplinas por arrastar com auditoria e bump de versão
        $versionBefore = SetebanConteudoVersao::currentVersion();

        Livewire::test(DisciplinasRelationManager::class, [
            'ownerRecord' => $curso,
            'pageClass' => EditSetebanCurso::class,
        ])
            ->call('reorderTable', [(string) $disc2->id, (string) $disc1->id]);

        $disc1->refresh();
        $disc2->refresh();
        $this->assertSame(1, $disc2->ordem);
        $this->assertSame(2, $disc1->ordem);
        $this->assertSame($versionBefore + 1, SetebanConteudoVersao::currentVersion());
        $this->assertDatabaseHas('seteban_conteudo_audit_logs', [
            'recurso' => 'seteban_disciplinas',
            'acao' => 'reordered',
            'user_id' => $editor->id,
        ]);

        // 4. Exclui disciplina
        Livewire::test(DisciplinasRelationManager::class, [
            'ownerRecord' => $curso,
            'pageClass' => EditSetebanCurso::class,
        ])
            ->callTableAction(DeleteAction::class, $disc2);

        $this->assertDatabaseMissing('seteban_disciplinas', ['id' => $disc2->id]);
        $this->assertSame(80, $curso->cargaHorariaCalculada());
    }

    public function test_inactive_course_leaves_public_options_but_remains_visible_in_old_enrollments(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $secretary = User::factory()->create([
            'role' => UserRole::SETEBAN_SECRETARY,
            'is_active' => true,
        ]);

        $ativo = SetebanCurso::factory()->create([
            'slug' => 'bacharel-livre-em-teologia',
            'nome' => 'Bacharel Livre em Teologia',
            'ativo' => true,
        ]);

        $inativado = SetebanCurso::factory()->create([
            'slug' => 'curso-extensao-missoes',
            'nome' => 'Extensão em Missões',
            'ativo' => true,
        ]);

        $inscricao = SetebanInscricao::factory()->create([
            'nome' => 'Aluno Antigo de Missões',
            'curso' => 'curso-extensao-missoes',
        ]);

        $this->actingAs($editor);

        Livewire::test(EditSetebanCurso::class, ['record' => $inativado->getRouteKey()])
            ->fillForm(['ativo' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $inativado->refresh();
        $this->assertFalse($inativado->ativo);

        // Sai do site e do formulário de matrícula
        $ativos = SetebanCurso::opcoesAtivos();
        $this->assertArrayHasKey($ativo->slug, $ativos);
        $this->assertArrayNotHasKey($inativado->slug, $ativos);
        $this->assertCount(1, SetebanCurso::query()->ativos()->get());

        // Continua visível nas inscrições antigas
        $this->assertSame('Extensão em Missões', SetebanInscricao::cursoLabel('curso-extensao-missoes'));

        $this->actingAs($secretary)
            ->get(SetebanInscricaoResource::getUrl('view', ['record' => $inscricao], panel: 'admin'))
            ->assertSuccessful()
            ->assertSee('Aluno Antigo de Missões')
            ->assertSee('Extensão em Missões');
    }
}
