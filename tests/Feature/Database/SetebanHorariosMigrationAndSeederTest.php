<?php

namespace Tests\Feature\Database;

use App\Enums\SetebanHorarioTipo;
use App\Models\SetebanHorario;
use App\Models\SetebanUnidade;
use Database\Seeders\SetebanHorarioSeeder;
use Database\Seeders\SetebanUnidadeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SetebanHorariosMigrationAndSeederTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_FILE = 'migrations/2026_12_09_170000_create_seteban_horarios_table.php';

    public function test_migration_creates_table_columns_indexes_and_rolls_back_cleanly(): void
    {
        $this->assertTrue(Schema::hasTable('seteban_horarios'));
        $this->assertTrue(Schema::hasColumns('seteban_horarios', [
            'id',
            'unidade_id',
            'tipo',
            'dias_semana',
            'hora_inicio',
            'hora_fim',
            'observacao',
            'ordem',
            'updated_by',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('seteban_horarios', ['unidade_id', 'tipo', 'ordem']));

        $rolledBack = false;

        try {
            $this->runMigrationMethod('down');
            $rolledBack = true;
            $this->assertFalse(Schema::hasTable('seteban_horarios'));

            $this->runMigrationMethod('up');
            $rolledBack = false;
            $this->assertTrue(Schema::hasTable('seteban_horarios'));
        } finally {
            if ($rolledBack) {
                $this->runMigrationMethod('up');
            }
        }
    }

    public function test_seeder_reproduces_current_schedules_with_fallback_for_units_without_schedules_and_is_idempotent(): void
    {
        $this->seed([
            SetebanUnidadeSeeder::class,
            SetebanHorarioSeeder::class,
        ]);

        $this->assertDatabaseCount('seteban_horarios', 7);

        /** @var SetebanUnidade $sede */
        $sede = SetebanUnidade::query()->where('slug', 'sede')->firstOrFail();
        $sedeAtendimento = $sede->horariosAtendimento()->get();
        $sedeAulas = $sede->horariosAula()->get();

        $this->assertCount(1, $sedeAtendimento);
        $this->assertSame(['seg', 'ter', 'qui'], $sedeAtendimento[0]->dias_semana);
        $this->assertSame('19:00', $sedeAtendimento[0]->hora_inicio);
        $this->assertSame('22:00', $sedeAtendimento[0]->hora_fim);

        $this->assertCount(2, $sedeAulas);
        $this->assertSame(['seg', 'ter', 'qui'], $sedeAulas[0]->dias_semana);
        $this->assertSame('19:30', $sedeAulas[0]->hora_inicio);
        $this->assertSame('20:50', $sedeAulas[0]->hora_fim);
        $this->assertSame('21:00', $sedeAulas[1]->hora_inicio);
        $this->assertSame('22:20', $sedeAulas[1]->hora_fim);

        foreach (['renovo', 'filadelfia'] as $slug) {
            /** @var SetebanUnidade $ext */
            $ext = SetebanUnidade::query()->where('slug', $slug)->firstOrFail();
            $aulas = $ext->horariosAula()->get();
            $this->assertCount(2, $aulas);
            $this->assertSame(['sex'], $aulas[0]->dias_semana);
            $this->assertSame('19:30', $aulas[0]->hora_inicio);
            $this->assertSame('21:45', $aulas[0]->hora_fim);
            $this->assertSame(['sab'], $aulas[1]->dias_semana);
            $this->assertSame('14:00', $aulas[1]->hora_inicio);
            $this->assertSame('20:00', $aulas[1]->hora_fim);

            $this->assertSame(
                SetebanHorario::MENSAGEM_SEM_HORARIO,
                $ext->resumoHorarios(SetebanHorarioTipo::ATENDIMENTO),
            );
        }

        // Anápolis e Rio Verde não têm horários cadastrados e retornam fallback amigável (nunca vazio)
        foreach (['anapolis', 'rio-verde'] as $slug) {
            /** @var SetebanUnidade $pendente */
            $pendente = SetebanUnidade::query()->where('slug', $slug)->firstOrFail();
            $this->assertCount(0, $pendente->horarios()->get());
            $this->assertSame(SetebanHorario::MENSAGEM_SEM_HORARIO, $pendente->resumoHorarios());
            $this->assertSame(SetebanHorario::MENSAGEM_SEM_HORARIO, $pendente->resumoHorarios(SetebanHorarioTipo::AULA));
            $this->assertSame(SetebanHorario::MENSAGEM_SEM_HORARIO, $pendente->resumoHorarios(SetebanHorarioTipo::ATENDIMENTO));
        }

        // Idempotência: executar o seeder de novo não duplica nem sobrescreve edições
        $sedeAulas[0]->update(['observacao' => '1º tempo']);
        $this->seed(SetebanHorarioSeeder::class);

        $this->assertDatabaseCount('seteban_horarios', 7);
        $this->assertSame('1º tempo', $sedeAulas[0]->fresh()?->observacao);
    }

    private function runMigrationMethod(string $method): void
    {
        $migration = require database_path(self::MIGRATION_FILE);
        $callback = [$migration, $method];
        $this->assertTrue(is_callable($callback), "Método {$method} não encontrado.");
        $callback();
    }
}
