<?php

namespace Tests\Feature\Database;

use App\Enums\SetebanUnidadeTipo;
use App\Models\SetebanUnidade;
use Database\Seeders\SetebanUnidadeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SetebanUnidadesMigrationAndSeederTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_FILE = 'migrations/2026_12_09_160000_create_seteban_unidades_table.php';

    private const CHILD_HORARIOS_MIGRATION_FILE = 'migrations/2026_12_09_170000_create_seteban_horarios_table.php';

    private const CHILD_CURSOS_MIGRATION_FILE = 'migrations/2026_12_09_180000_create_seteban_cursos_table.php';

    private const CHILD_DISCIPLINAS_MIGRATION_FILE = 'migrations/2026_12_09_180100_create_seteban_disciplinas_table.php';

    private const CHILD_VALORES_MIGRATION_FILE = 'migrations/2026_12_09_190100_create_seteban_valores_table.php';

    public function test_migration_creates_table_columns_indexes_and_rolls_back_cleanly(): void
    {
        $this->assertTrue(Schema::hasTable('seteban_unidades'));
        $this->assertTrue(Schema::hasColumns('seteban_unidades', [
            'id',
            'slug',
            'nome',
            'tipo',
            'vinculada_a',
            'igreja',
            'logradouro',
            'bairro',
            'cidade',
            'uf',
            'cep',
            'direcao',
            'telefone',
            'whatsapp',
            'email',
            'foto_caminho',
            'foto_original',
            'foto_alt',
            'foto_largura',
            'foto_altura',
            'ordem',
            'ativa',
            'updated_by',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('seteban_unidades', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('seteban_unidades', ['vinculada_a']));
        $this->assertTrue(Schema::hasIndex('seteban_unidades', ['ordem']));
        $this->assertTrue(Schema::hasIndex('seteban_unidades', ['ativa', 'ordem']));

        $valoresRolledBack = false;
        $disciplinasRolledBack = false;
        $cursosRolledBack = false;
        $horariosRolledBack = false;
        $unidadesRolledBack = false;

        try {
            if (Schema::hasTable('seteban_valores')) {
                $this->runMigrationMethod('down', self::CHILD_VALORES_MIGRATION_FILE);
                $valoresRolledBack = true;
            }

            if (Schema::hasTable('seteban_disciplinas')) {
                $this->runMigrationMethod('down', self::CHILD_DISCIPLINAS_MIGRATION_FILE);
                $disciplinasRolledBack = true;
            }

            if (Schema::hasTable('seteban_curso_unidade') || Schema::hasTable('seteban_cursos')) {
                $this->runMigrationMethod('down', self::CHILD_CURSOS_MIGRATION_FILE);
                $cursosRolledBack = true;
            }

            if (Schema::hasTable('seteban_horarios')) {
                $this->runMigrationMethod('down', self::CHILD_HORARIOS_MIGRATION_FILE);
                $horariosRolledBack = true;
            }

            $this->runMigrationMethod('down');
            $unidadesRolledBack = true;
            $this->assertFalse(Schema::hasTable('seteban_unidades'));

            $this->runMigrationMethod('up');
            $unidadesRolledBack = false;
            $this->assertTrue(Schema::hasTable('seteban_unidades'));

            if ($horariosRolledBack) {
                $this->runMigrationMethod('up', self::CHILD_HORARIOS_MIGRATION_FILE);
                $horariosRolledBack = false;
            }

            if ($cursosRolledBack) {
                $this->runMigrationMethod('up', self::CHILD_CURSOS_MIGRATION_FILE);
                $cursosRolledBack = false;
            }

            if ($disciplinasRolledBack) {
                $this->runMigrationMethod('up', self::CHILD_DISCIPLINAS_MIGRATION_FILE);
                $disciplinasRolledBack = false;
            }

            if ($valoresRolledBack) {
                $this->runMigrationMethod('up', self::CHILD_VALORES_MIGRATION_FILE);
                $valoresRolledBack = false;
            }
        } finally {
            if ($unidadesRolledBack) {
                $this->runMigrationMethod('up');
            }

            if ($horariosRolledBack) {
                $this->runMigrationMethod('up', self::CHILD_HORARIOS_MIGRATION_FILE);
            }

            if ($cursosRolledBack) {
                $this->runMigrationMethod('up', self::CHILD_CURSOS_MIGRATION_FILE);
            }

            if ($disciplinasRolledBack) {
                $this->runMigrationMethod('up', self::CHILD_DISCIPLINAS_MIGRATION_FILE);
            }

            if ($valoresRolledBack) {
                $this->runMigrationMethod('up', self::CHILD_VALORES_MIGRATION_FILE);
            }
        }
    }

    public function test_seeder_reproduces_the_five_current_units_with_exact_slugs_and_is_idempotent(): void
    {
        $this->seed(SetebanUnidadeSeeder::class);

        $unidades = SetebanUnidade::query()->ordenadas()->get();
        $this->assertCount(5, $unidades);

        $this->assertSame(
            ['sede', 'renovo', 'filadelfia', 'anapolis', 'rio-verde'],
            $unidades->pluck('slug')->all(),
        );

        /** @var SetebanUnidade $sede */
        $sede = $unidades->firstWhere('slug', 'sede');
        $this->assertSame('Sede — Goiânia', $sede->nome);
        $this->assertSame(SetebanUnidadeTipo::SEDE, $sede->tipo);
        $this->assertNull($sede->vinculada_a);
        $this->assertSame('IV Igreja Batista em Goiânia', $sede->igreja);
        $this->assertSame('Av. Independência, nº 4565', $sede->logradouro);
        $this->assertSame('Setor Central', $sede->bairro);
        $this->assertSame('Goiânia', $sede->cidade);
        $this->assertSame('GO', $sede->uf);
        $this->assertSame('74045-010', $sede->cep);
        $this->assertSame('Pr. Lucas Meireles de Assis', $sede->direcao);
        $this->assertSame('(62) 98163-1570', $sede->whatsapp);
        $this->assertNull($sede->telefone);
        $this->assertSame('secretaria@setebango.com.br', $sede->email);
        $this->assertSame('/img/fotos/sede-fachada-iv-igreja-batista.jpg', $sede->foto_caminho);
        $this->assertSame('Fachada da IV Igreja Batista em Goiânia, onde funciona a sede do SETEBAN-GO', $sede->foto_alt);
        $this->assertSame(688, $sede->foto_largura);
        $this->assertSame(560, $sede->foto_altura);
        $this->assertSame(1, $sede->ordem);
        $this->assertTrue($sede->ativa);

        /** @var SetebanUnidade $renovo */
        $renovo = $unidades->firstWhere('slug', 'renovo');
        $this->assertSame(SetebanUnidadeTipo::EXTENSAO, $renovo->tipo);
        $this->assertSame('sede', $renovo->vinculada_a);
        $this->assertSame('Igreja Batista Nacional Renovo', $renovo->igreja);
        $this->assertSame('(62) 99370-3446', $renovo->whatsapp);
        $this->assertSame('setebangoiasextensaorenovo@gmail.com', $renovo->email);
        $this->assertSame(2, $renovo->ordem);

        /** @var SetebanUnidade $filadelfia */
        $filadelfia = $unidades->firstWhere('slug', 'filadelfia');
        $this->assertSame('sede', $filadelfia->vinculada_a);
        $this->assertSame('(62) 3284-2899', $filadelfia->telefone);
        $this->assertSame('sec.ext01@setebango.com.br', $filadelfia->email);
        $this->assertSame(3, $filadelfia->ordem);

        /** @var SetebanUnidade $anapolis */
        $anapolis = $unidades->firstWhere('slug', 'anapolis');
        $this->assertSame('Anápolis', $anapolis->cidade);
        $this->assertSame('75040-040', $anapolis->cep);
        $this->assertSame('Pr. Jesus Aparecido dos Santos Silva', $anapolis->direcao);
        $this->assertSame(4, $anapolis->ordem);

        /** @var SetebanUnidade $rioVerde */
        $rioVerde = $unidades->firstWhere('slug', 'rio-verde');
        $this->assertSame('Rio Verde', $rioVerde->cidade);
        $this->assertSame('75906-252', $rioVerde->cep);
        $this->assertSame('Pr. Antônio Ulisses Azeredo', $rioVerde->direcao);
        $this->assertSame(5, $rioVerde->ordem);

        // Idempotência: edição manual não é sobrescrita ao rodar o seeder novamente
        $sede->update(['direcao' => 'Pr. Direção Atualizada']);
        $this->seed(SetebanUnidadeSeeder::class);

        $this->assertDatabaseCount('seteban_unidades', 5);
        $this->assertSame('Pr. Direção Atualizada', $sede->fresh()?->direcao);
    }

    private function runMigrationMethod(string $method, string $relativePath = self::MIGRATION_FILE): void
    {
        $migration = require database_path($relativePath);
        $callback = [$migration, $method];
        $this->assertTrue(is_callable($callback), "Método {$method} não encontrado.");
        $callback();
    }
}
