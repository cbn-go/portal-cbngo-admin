<?php

namespace Tests\Feature\Database;

use App\Enums\SetebanDisciplinaTipo;
use App\Models\SetebanCurso;
use Database\Seeders\SetebanCursoSeeder;
use Database\Seeders\SetebanUnidadeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SetebanCursosMigrationAndSeederTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_CURSOS = 'migrations/2026_12_09_180000_create_seteban_cursos_table.php';

    private const MIGRATION_DISCIPLINAS = 'migrations/2026_12_09_180100_create_seteban_disciplinas_table.php';

    private const CHILD_CURSO_FLAG = 'migrations/2026_12_09_190000_add_exibir_valores_site_to_seteban_cursos_table.php';

    private const CHILD_VALORES = 'migrations/2026_12_09_190100_create_seteban_valores_table.php';

    public function test_migrations_create_tables_columns_indexes_and_roll_back_cleanly(): void
    {
        $this->assertTrue(Schema::hasTable('seteban_cursos'));
        $this->assertTrue(Schema::hasColumns('seteban_cursos', [
            'id',
            'slug',
            'nome',
            'tipo',
            'modalidade',
            'duracao',
            'carga_horaria_total',
            'objetivo',
            'publico',
            'requisitos_admissao',
            'inclui_projeto_final',
            'ordem',
            'ativo',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertTrue(Schema::hasIndex('seteban_cursos', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('seteban_cursos', ['ordem']));
        $this->assertTrue(Schema::hasIndex('seteban_cursos', ['ativo', 'ordem']));

        $this->assertTrue(Schema::hasTable('seteban_curso_unidade'));
        $this->assertTrue(Schema::hasColumns('seteban_curso_unidade', ['curso_id', 'unidade_id']));

        $this->assertTrue(Schema::hasTable('seteban_disciplinas'));
        $this->assertTrue(Schema::hasColumns('seteban_disciplinas', [
            'id',
            'curso_id',
            'semestre',
            'ordem',
            'nome',
            'tipo',
            'carga_horaria',
            'ementa',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertTrue(Schema::hasIndex('seteban_disciplinas', ['curso_id', 'semestre', 'ordem']));

        $valoresDown = false;
        $flagDown = false;
        $disciplinasDown = false;
        $cursosDown = false;

        try {
            if (Schema::hasTable('seteban_valores')) {
                $this->runMigrationMethod(self::CHILD_VALORES, 'down');
                $valoresDown = true;
            }

            if (Schema::hasColumn('seteban_cursos', 'exibir_valores_site')) {
                $this->runMigrationMethod(self::CHILD_CURSO_FLAG, 'down');
                $flagDown = true;
            }

            $this->runMigrationMethod(self::MIGRATION_DISCIPLINAS, 'down');
            $disciplinasDown = true;
            $this->assertFalse(Schema::hasTable('seteban_disciplinas'));

            $this->runMigrationMethod(self::MIGRATION_CURSOS, 'down');
            $cursosDown = true;
            $this->assertFalse(Schema::hasTable('seteban_curso_unidade'));
            $this->assertFalse(Schema::hasTable('seteban_cursos'));

            $this->runMigrationMethod(self::MIGRATION_CURSOS, 'up');
            $cursosDown = false;
            $this->assertTrue(Schema::hasTable('seteban_cursos'));
            $this->assertTrue(Schema::hasTable('seteban_curso_unidade'));

            $this->runMigrationMethod(self::MIGRATION_DISCIPLINAS, 'up');
            $disciplinasDown = false;
            $this->assertTrue(Schema::hasTable('seteban_disciplinas'));

            if ($flagDown) {
                $this->runMigrationMethod(self::CHILD_CURSO_FLAG, 'up');
                $flagDown = false;
            }

            if ($valoresDown) {
                $this->runMigrationMethod(self::CHILD_VALORES, 'up');
                $valoresDown = false;
            }
        } finally {
            if ($cursosDown) {
                $this->runMigrationMethod(self::MIGRATION_CURSOS, 'up');
            }
            if ($disciplinasDown) {
                $this->runMigrationMethod(self::MIGRATION_DISCIPLINAS, 'up');
            }
            if ($flagDown) {
                $this->runMigrationMethod(self::CHILD_CURSO_FLAG, 'up');
            }
            if ($valoresDown) {
                $this->runMigrationMethod(self::CHILD_VALORES, 'up');
            }
        }
    }

    public function test_seeder_reproduces_current_course_units_and_37_grade_entries_and_is_idempotent(): void
    {
        $this->seed([
            SetebanUnidadeSeeder::class,
            SetebanCursoSeeder::class,
        ]);

        /** @var SetebanCurso $curso */
        $curso = SetebanCurso::query()->where('slug', 'bacharel-livre-em-teologia')->firstOrFail();

        $this->assertSame('Bacharel Livre em Teologia', $curso->nome);
        $this->assertSame('Presencial', $curso->modalidade);
        $this->assertTrue($curso->inclui_projeto_final);
        $this->assertTrue($curso->ativo);
        $this->assertIsArray($curso->publico);
        $this->assertCount(3, $curso->publico);

        $unidadesSlugs = $curso->unidades()->ordenadas()->pluck('slug')->all();
        $this->assertSame(['sede'], $unidadesSlugs);

        $disciplinas = $curso->disciplinas()->orderBy('ordem')->get();
        $this->assertCount(37, $disciplinas);
        $primeira = $disciplinas->first();
        $this->assertNotNull($primeira);
        $this->assertSame('Capelania', $primeira->nome);
        $this->assertSame(1, $primeira->ordem);
        $this->assertSame(1, $primeira->semestre);
        $this->assertSame(32, $primeira->carga_horaria);
        $this->assertSame(SetebanDisciplinaTipo::DISCIPLINA, $primeira->tipo);

        $ultima = $disciplinas->last();
        $this->assertNotNull($ultima);
        $this->assertSame('Projeto Final', $ultima->nome);
        $this->assertSame(37, $ultima->ordem);
        $this->assertNull($ultima->semestre);
        $this->assertNull($ultima->carga_horaria);
        $this->assertSame(SetebanDisciplinaTipo::PROJETO_FINAL, $ultima->tipo);

        // Matriz 2027.1: 6 semestres x 6 disciplinas x 32 h/a = 1.152 h/a.
        $porSemestre = $disciplinas->where('tipo', SetebanDisciplinaTipo::DISCIPLINA)->countBy('semestre')->all();
        $this->assertSame([1 => 6, 2 => 6, 3 => 6, 4 => 6, 5 => 6, 6 => 6], $porSemestre);
        $this->assertSame(1152, $curso->cargaHorariaCalculada());
        $this->assertSame(1152, $curso->carga_horaria_total);
        $this->assertSame('6 semestres', $curso->duracao);
        $this->assertFalse($disciplinas->contains(fn ($d): bool => str_starts_with($d->nome, 'Língua Portuguesa')));
        $this->assertTrue($disciplinas->contains('nome', 'Culto, Liturgia e Adoração'));

        // Idempotência: executar de novo não duplica nem sobrescreve edições
        $curso->update(['duracao' => '4 anos (8 semestres)']);
        $this->seed(SetebanCursoSeeder::class);

        $this->assertDatabaseCount('seteban_cursos', 2);
        $this->assertDatabaseCount('seteban_disciplinas', 37);
        $this->assertSame('4 anos (8 semestres)', $curso->fresh()?->duracao);

        /** @var SetebanCurso $basica */
        $basica = SetebanCurso::query()->where('slug', 'teologia-basica')->firstOrFail();
        $this->assertSame('Teologia Básica', $basica->nome);
        $this->assertSame('Presencial', $basica->modalidade);
        $this->assertSame('2 anos', $basica->duracao);
        $this->assertFalse($basica->inclui_projeto_final);
        $this->assertFalse($basica->exibir_valores_site);
        $this->assertSame(['renovo', 'filadelfia'], $basica->unidades()->ordenadas()->pluck('slug')->all());
        $this->assertSame(0, $basica->disciplinas()->count());
    }

    private function runMigrationMethod(string $relativePath, string $method): void
    {
        $migration = require database_path($relativePath);
        $callback = [$migration, $method];
        $this->assertTrue(is_callable($callback), "Método {$method} não encontrado em {$relativePath}.");
        $callback();
    }
}
