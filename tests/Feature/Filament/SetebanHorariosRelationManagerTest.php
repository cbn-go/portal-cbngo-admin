<?php

namespace Tests\Feature\Filament;

use App\Enums\SetebanHorarioTipo;
use App\Enums\UserRole;
use App\Filament\Resources\SetebanUnidadeResource;
use App\Filament\Resources\SetebanUnidadeResource\Pages\EditSetebanUnidade;
use App\Filament\Resources\SetebanUnidadeResource\RelationManagers\HorariosRelationManager;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanHorario;
use App\Models\SetebanUnidade;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanHorariosRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_horarios_are_managed_inside_unit_relation_manager_without_standalone_resource(): void
    {
        $this->assertContains(
            HorariosRelationManager::class,
            SetebanUnidadeResource::getRelations(),
        );

        // Nenhuma tela solta registrada para SetebanHorario
        $resources = Filament::getPanel('admin')->getResources();
        foreach ($resources as $resourceClass) {
            $this->assertNotSame(SetebanHorario::class, $resourceClass::getModel());
        }

        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $unidade = SetebanUnidade::factory()->create();

        $this->actingAs($editor)
            ->get(SetebanUnidadeResource::getUrl('edit', ['record' => $unidade], panel: 'admin'))
            ->assertSuccessful()
            ->assertSee('Horários de Aula e Atendimento');
    }

    public function test_editor_can_create_edit_reorder_and_delete_schedules_with_audit_and_version_bump(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $unidade = SetebanUnidade::factory()->create([
            'slug' => 'anapolis',
            'nome' => 'Extensão Anápolis',
        ]);

        // Sem horários -> fallback amigável
        $this->assertSame(SetebanHorario::MENSAGEM_SEM_HORARIO, $unidade->resumoHorarios());

        $this->actingAs($editor);
        $initialVersion = SetebanConteudoVersao::currentVersion();

        // 1. Cadastra horário de aula
        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'tipo' => SetebanHorarioTipo::AULA->value,
                'dias_semana' => ['qui', 'seg', 'ter'],
                'hora_inicio' => '19:30',
                'hora_fim' => '20:50',
                'observacao' => '1º tempo',
                'ordem' => 1,
            ])
            ->assertHasNoTableActionErrors();

        /** @var SetebanHorario $aula1 */
        $aula1 = $unidade->horarios()->firstOrFail();
        $this->assertSame(SetebanHorarioTipo::AULA, $aula1->tipo);
        $this->assertSame(['seg', 'ter', 'qui'], $aula1->dias_semana);
        $this->assertSame('19:30', $aula1->hora_inicio);
        $this->assertSame('20:50', $aula1->hora_fim);
        $this->assertSame('1º tempo', $aula1->observacao);
        $this->assertSame($editor->id, $aula1->updated_by);
        $this->assertSame($initialVersion + 1, SetebanConteudoVersao::currentVersion());

        // 2. Cadastra intervalo contíguo no mesmo dia/tipo (20:50–22:10) -> permitido
        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'tipo' => SetebanHorarioTipo::AULA->value,
                'dias_semana' => ['seg', 'ter', 'qui'],
                'hora_inicio' => '20:50',
                'hora_fim' => '22:10',
                'observacao' => '2º tempo',
                'ordem' => 2,
            ])
            ->assertHasNoTableActionErrors();

        // 3. Cadastra horário de atendimento sobreposto aos dias/horas das aulas -> permitido (tipo diferente!)
        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'tipo' => SetebanHorarioTipo::ATENDIMENTO->value,
                'dias_semana' => ['seg', 'ter', 'qui'],
                'hora_inicio' => '19:00',
                'hora_fim' => '22:00',
                'observacao' => 'Exceto feriados',
                'ordem' => 1,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertCount(3, $unidade->horarios()->get());
        $this->assertNotSame(SetebanHorario::MENSAGEM_SEM_HORARIO, $unidade->resumoHorarios());
        $this->assertStringContainsString('19:30', $unidade->resumoHorarios(SetebanHorarioTipo::AULA));
        $this->assertStringContainsString('Exceto feriados', $unidade->resumoHorarios(SetebanHorarioTipo::ATENDIMENTO));

        // 4. Edição do próprio horário sem falso conflito de sobreposição
        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->callTableAction(EditAction::class, $aula1, data: [
                'tipo' => SetebanHorarioTipo::AULA->value,
                'dias_semana' => ['seg', 'ter', 'qui'],
                'hora_inicio' => '19:30',
                'hora_fim' => '20:50',
                'observacao' => 'Quinzenal',
                'ordem' => 1,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('Quinzenal', $aula1->fresh()?->observacao);

        // 5. Reordenação por arrastar atualiza ordem, auditoria e incrementa versão
        $aula2 = $unidade->horariosAula()->where('hora_inicio', '20:50')->firstOrFail();
        $versionBeforeReorder = SetebanConteudoVersao::currentVersion();

        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->call('reorderTable', [(string) $aula2->id, (string) $aula1->id]);

        $aula1->refresh();
        $aula2->refresh();
        $this->assertSame(1, $aula2->ordem);
        $this->assertSame(2, $aula1->ordem);
        $this->assertSame($versionBeforeReorder + 1, SetebanConteudoVersao::currentVersion());
        $this->assertDatabaseHas('seteban_conteudo_audit_logs', [
            'recurso' => 'seteban_horarios',
            'acao' => 'reordered',
            'user_id' => $editor->id,
        ]);

        // 6. Exclusão via RelationManager
        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->callTableAction(DeleteAction::class, $aula2);

        $this->assertDatabaseMissing('seteban_horarios', ['id' => $aula2->id]);
        $this->assertSame(
            1,
            SetebanConteudoAuditLog::query()
                ->where('recurso', 'seteban_horarios')
                ->where('registro_id', $aula2->id)
                ->where('acao', 'deleted')
                ->count(),
        );
    }

    public function test_rejects_end_before_or_equal_to_start_and_overlapping_same_day_same_type(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $unidade = SetebanUnidade::factory()->create();

        SetebanHorario::factory()->create([
            'unidade_id' => $unidade->id,
            'tipo' => SetebanHorarioTipo::AULA,
            'dias_semana' => ['seg', 'ter'],
            'hora_inicio' => '19:30',
            'hora_fim' => '20:50',
        ]);

        $this->actingAs($editor);

        // 1. Fim antes do início recusado no formulário Filament
        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'tipo' => SetebanHorarioTipo::AULA->value,
                'dias_semana' => ['qua'],
                'hora_inicio' => '21:00',
                'hora_fim' => '19:30',
            ])
            ->assertHasTableActionErrors(['hora_fim']);

        // 2. Fim igual ao início recusado no formulário Filament
        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'tipo' => SetebanHorarioTipo::AULA->value,
                'dias_semana' => ['qua'],
                'hora_inicio' => '19:30',
                'hora_fim' => '19:30',
            ])
            ->assertHasTableActionErrors(['hora_fim']);

        // 3. Sobreposição parcial no mesmo dia ('ter') e mesmo tipo ('aula') recusada
        Livewire::test(HorariosRelationManager::class, [
            'ownerRecord' => $unidade,
            'pageClass' => EditSetebanUnidade::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'tipo' => SetebanHorarioTipo::AULA->value,
                'dias_semana' => ['ter', 'qui'],
                'hora_inicio' => '20:00',
                'hora_fim' => '21:30',
            ])
            ->assertHasTableActionErrors(['hora_fim']);

        // 4. Sobreposição em faixa contida/duplicada recusada também direto no Model (Eloquent)
        try {
            SetebanHorario::query()->create([
                'unidade_id' => $unidade->id,
                'tipo' => SetebanHorarioTipo::AULA,
                'dias_semana' => ['seg'],
                'hora_inicio' => '19:00',
                'hora_fim' => '20:00',
            ]);
            $this->fail('Esperava ValidationException para sobreposição no Model.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('hora_fim', $e->errors());
        }

        // 5. Fim antes do início recusado também direto no Model (Eloquent)
        try {
            SetebanHorario::query()->create([
                'unidade_id' => $unidade->id,
                'tipo' => SetebanHorarioTipo::ATENDIMENTO,
                'dias_semana' => ['sex'],
                'hora_inicio' => '18:00',
                'hora_fim' => '17:00',
            ]);
            $this->fail('Esperava ValidationException para fim antes do início no Model.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('hora_fim', $e->errors());
        }

        // Apenas o registro inicial existe no banco
        $this->assertDatabaseCount('seteban_horarios', 1);
    }
}
