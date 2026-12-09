<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SetebanConteudoFundacaoMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_VERSAO = 'migrations/2026_12_09_150000_create_seteban_conteudo_versao_table.php';

    private const MIGRATION_AUDIT = 'migrations/2026_12_09_150100_create_seteban_conteudo_audit_logs_table.php';

    private const MIGRATION_MIDIAS = 'migrations/2026_12_09_150200_create_seteban_midias_table.php';

    private const MIGRATION_USERS_FLAG = 'migrations/2026_12_09_150300_add_can_access_seteban_site_to_users_table.php';

    public function test_foundation_migrations_create_expected_tables_columns_and_seed_initial_version(): void
    {
        $this->assertTrue(Schema::hasTable('seteban_conteudo_versao'));
        $this->assertTrue(Schema::hasColumns('seteban_conteudo_versao', [
            'id',
            'versao',
            'ultimo_recurso',
            'updated_by',
            'created_at',
            'updated_at',
        ]));

        $initial = DB::table('seteban_conteudo_versao')->where('id', 1)->first();
        $this->assertNotNull($initial);
        $this->assertSame(1, (int) $initial->versao);

        $this->assertTrue(Schema::hasTable('seteban_conteudo_audit_logs'));
        $this->assertTrue(Schema::hasColumns('seteban_conteudo_audit_logs', [
            'id',
            'recurso',
            'registro_id',
            'acao',
            'user_id',
            'valores_anteriores',
            'valores_novos',
            'ip',
            'user_agent',
            'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('seteban_conteudo_audit_logs', 'updated_at'));
        $this->assertTrue(Schema::hasIndex('seteban_conteudo_audit_logs', ['recurso', 'registro_id', 'created_at']));
        $this->assertTrue(Schema::hasIndex('seteban_conteudo_audit_logs', ['user_id', 'created_at']));
        $this->assertTrue(Schema::hasIndex('seteban_conteudo_audit_logs', ['created_at']));

        $this->assertTrue(Schema::hasTable('seteban_midias'));
        $this->assertTrue(Schema::hasColumns('seteban_midias', [
            'id',
            'titulo',
            'pasta',
            'caminho',
            'caminho_original',
            'texto_alternativo',
            'largura',
            'altura',
            'mime_type',
            'tamanho_bytes',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertTrue(Schema::hasIndex('seteban_midias', ['pasta']));

        $this->assertTrue(Schema::hasColumn('users', 'can_access_seteban_site'));
    }

    public function test_foundation_migrations_roll_back_and_reapply_cleanly(): void
    {
        $migrations = [
            self::MIGRATION_VERSAO,
            self::MIGRATION_AUDIT,
            self::MIGRATION_MIDIAS,
            self::MIGRATION_USERS_FLAG,
        ];

        try {
            foreach (array_reverse($migrations) as $file) {
                $this->runMigrationMethod($file, 'down');
            }

            $this->assertFalse(Schema::hasColumn('users', 'can_access_seteban_site'));
            $this->assertFalse(Schema::hasTable('seteban_midias'));
            $this->assertFalse(Schema::hasTable('seteban_conteudo_audit_logs'));
            $this->assertFalse(Schema::hasTable('seteban_conteudo_versao'));

            foreach ($migrations as $file) {
                $this->runMigrationMethod($file, 'up');
            }

            $this->assertTrue(Schema::hasTable('seteban_conteudo_versao'));
            $this->assertTrue(Schema::hasTable('seteban_conteudo_audit_logs'));
            $this->assertTrue(Schema::hasTable('seteban_midias'));
            $this->assertTrue(Schema::hasColumn('users', 'can_access_seteban_site'));
            $this->assertNotNull(DB::table('seteban_conteudo_versao')->where('id', 1)->first());
        } finally {
            if (! Schema::hasTable('seteban_conteudo_versao')) {
                $this->runMigrationMethod(self::MIGRATION_VERSAO, 'up');
            }
            if (! Schema::hasTable('seteban_conteudo_audit_logs')) {
                $this->runMigrationMethod(self::MIGRATION_AUDIT, 'up');
            }
            if (! Schema::hasTable('seteban_midias')) {
                $this->runMigrationMethod(self::MIGRATION_MIDIAS, 'up');
            }
            if (! Schema::hasColumn('users', 'can_access_seteban_site')) {
                $this->runMigrationMethod(self::MIGRATION_USERS_FLAG, 'up');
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
