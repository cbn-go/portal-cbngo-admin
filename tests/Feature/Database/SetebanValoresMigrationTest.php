<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SetebanValoresMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_CURSO_FLAG = 'migrations/2026_12_09_190000_add_exibir_valores_site_to_seteban_cursos_table.php';

    private const MIGRATION_VALORES = 'migrations/2026_12_09_190100_create_seteban_valores_table.php';

    public function test_migrations_create_column_and_table_and_roll_back_cleanly(): void
    {
        $this->assertTrue(Schema::hasColumn('seteban_cursos', 'exibir_valores_site'));

        $this->assertTrue(Schema::hasTable('seteban_valores'));
        $this->assertTrue(Schema::hasColumns('seteban_valores', [
            'id',
            'curso_id',
            'unidade_id',
            'descricao',
            'valor_centavos',
            'parcelas',
            'observacao',
            'vigencia_inicio',
            'vigencia_fim',
            'ordem',
            'updated_by',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('seteban_valores', ['curso_id', 'unidade_id', 'vigencia_inicio', 'vigencia_fim']));
        $this->assertTrue(Schema::hasIndex('seteban_valores', ['ordem']));

        $valoresDown = false;
        $flagDown = false;

        try {
            $this->runMigrationMethod(self::MIGRATION_VALORES, 'down');
            $valoresDown = true;
            $this->assertFalse(Schema::hasTable('seteban_valores'));

            $this->runMigrationMethod(self::MIGRATION_CURSO_FLAG, 'down');
            $flagDown = true;
            $this->assertFalse(Schema::hasColumn('seteban_cursos', 'exibir_valores_site'));

            $this->runMigrationMethod(self::MIGRATION_CURSO_FLAG, 'up');
            $flagDown = false;
            $this->assertTrue(Schema::hasColumn('seteban_cursos', 'exibir_valores_site'));

            $this->runMigrationMethod(self::MIGRATION_VALORES, 'up');
            $valoresDown = false;
            $this->assertTrue(Schema::hasTable('seteban_valores'));
        } finally {
            if ($flagDown) {
                $this->runMigrationMethod(self::MIGRATION_CURSO_FLAG, 'up');
            }
            if ($valoresDown) {
                $this->runMigrationMethod(self::MIGRATION_VALORES, 'up');
            }
        }
    }

    private function runMigrationMethod(string $relativePath, string $method): void
    {
        $migration = require database_path($relativePath);
        $callback = [$migration, $method];
        $this->assertTrue(is_callable($callback), "Método {$method} não encontrado em {$relativePath}.");
        $callback();
    }
}
