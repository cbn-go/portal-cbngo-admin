<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SetebanInscricoesMigrationTest extends TestCase
{
    private const MIGRATION_FILE = 'migrations/2026_12_08_150000_create_seteban_inscricoes_table.php';

    private const ACCESS_LOGS_MIGRATION_FILE = 'migrations/2026_12_08_160000_create_seteban_inscricao_access_logs_table.php';

    public function test_migration_runs_and_rolls_back_without_errors(): void
    {
        $migrationPath = database_path(self::MIGRATION_FILE);
        $this->assertFileExists($migrationPath);

        $hadAccessLogsTable = Schema::hasTable('seteban_inscricao_access_logs');

        try {
            // Ordem reversa de dependência (FK): remove tabela filha antes da tabela pai
            if ($hadAccessLogsTable) {
                $this->invokeMigration('down', self::ACCESS_LOGS_MIGRATION_FILE);
                $this->assertFalse(Schema::hasTable('seteban_inscricao_access_logs'));
            }

            if (Schema::hasTable('seteban_inscricoes')) {
                $this->invokeMigration('down');
            }

            $this->assertFalse(Schema::hasTable('seteban_inscricoes'));

            $this->invokeMigration('up');

            $this->assertTrue(Schema::hasTable('seteban_inscricoes'));
            $this->assertTrue(Schema::hasColumns('seteban_inscricoes', [
                'id',
                'nome',
                'email',
                'whatsapp',
                'whatsapp_digits',
                'cidade_uf',
                'igreja',
                'pastor',
                'curso',
                'modalidade',
                'unidade',
                'observacoes',
                'lgpd_consentimento_em',
                'origem',
                'created_at',
            ]));
            $this->assertFalse(Schema::hasColumn('seteban_inscricoes', 'updated_at'));
            $this->assertTrue(Schema::hasIndex('seteban_inscricoes', ['whatsapp_digits']));
            $this->assertTrue(Schema::hasIndex('seteban_inscricoes', ['unidade']));
            $this->assertTrue(Schema::hasIndex('seteban_inscricoes', ['created_at']));

            $this->invokeMigration('down');
            $this->assertFalse(Schema::hasTable('seteban_inscricoes'));

            // Deixa a tabela recriada para os demais testes da suíte
            $this->invokeMigration('up');
            $this->assertTrue(Schema::hasTable('seteban_inscricoes'));
        } finally {
            if (! Schema::hasTable('seteban_inscricoes')) {
                $this->invokeMigration('up');
            }

            if ($hadAccessLogsTable && ! Schema::hasTable('seteban_inscricao_access_logs')) {
                $this->invokeMigration('up', self::ACCESS_LOGS_MIGRATION_FILE);
            }
        }
    }

    public function test_raw_insert_applies_defaults_and_accepts_nullable_columns(): void
    {
        $this->ensureTableExists();

        $insertedId = DB::table('seteban_inscricoes')->insertGetId([
            'nome' => 'Maria Oliveira',
            'email' => 'maria.oliveira@example.com',
            'whatsapp' => '(62) 98163-1570',
            'whatsapp_digits' => '62981631570',
            'cidade_uf' => null,
            'igreja' => null,
            'pastor' => null,
            'curso' => 'bacharel-livre-em-teologia',
            'modalidade' => null,
            'unidade' => 'sede',
            'observacoes' => null,
            'lgpd_consentimento_em' => '2026-12-08 14:30:00',
        ]);

        try {
            $row = DB::table('seteban_inscricoes')->where('id', $insertedId)->first();

            $this->assertNotNull($row);
            $this->assertSame('Maria Oliveira', $row->nome);
            $this->assertSame('site-seteban', $row->origem);
            $this->assertNotNull($row->created_at);
            $this->assertNull($row->cidade_uf);
            $this->assertNull($row->igreja);
            $this->assertNull($row->pastor);
            $this->assertNull($row->modalidade);
            $this->assertNull($row->observacoes);
        } finally {
            DB::table('seteban_inscricoes')->where('id', $insertedId)->delete();
        }
    }

    public function test_raw_insert_rejects_missing_required_columns(): void
    {
        $this->ensureTableExists();

        $this->expectException(QueryException::class);

        DB::table('seteban_inscricoes')->insert([
            'nome' => null,
            'email' => 'sem-nome@example.com',
            'whatsapp' => '(62) 98163-1570',
            'whatsapp_digits' => '62981631570',
            'curso' => 'bacharel-livre-em-teologia',
            'unidade' => 'sede',
            'lgpd_consentimento_em' => '2026-12-08 14:30:00',
        ]);
    }

    private function ensureTableExists(): void
    {
        if (! Schema::hasTable('seteban_inscricoes')) {
            $this->invokeMigration('up');
        }
    }

    private function invokeMigration(string $method, string $file = self::MIGRATION_FILE): void
    {
        $migration = require database_path($file);
        $callback = [$migration, $method];

        $this->assertTrue(is_callable($callback), "A migration deve implementar {$method}().");
        $callback();
    }
}
