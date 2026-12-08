<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use PDOException;
use Tests\TestCase;

class SetebanSiteMysqlPrivilegesTest extends TestCase
{
    private const MIGRATION_FILE = 'migrations/2026_12_08_150000_create_seteban_inscricoes_table.php';

    public function test_seteban_site_user_can_only_insert_into_seteban_inscricoes(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Validação de privilégios GRANT do usuário seteban_site requer driver MySQL.');
        }

        if (! Schema::hasTable('seteban_inscricoes')) {
            $migration = require database_path(self::MIGRATION_FILE);
            $up = [$migration, 'up'];
            $this->assertTrue(is_callable($up));
            $up();
        }

        $host = (string) config('database.connections.mysql.host', '127.0.0.1');
        $port = (string) config('database.connections.mysql.port', '3306');
        $database = (string) config('database.connections.mysql.database');
        $grantHost = $host === 'localhost' ? 'localhost' : '%';
        $siteUser = 'seteban_site';
        $sitePassword = bin2hex(random_bytes(16));
        $uniqueEmail = 'priv-test-'.bin2hex(random_bytes(6)).'@example.com';

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_]+$/', $database);

        try {
            DB::unprepared("DROP USER IF EXISTS '{$siteUser}'@'{$grantHost}'");
            DB::unprepared("CREATE USER '{$siteUser}'@'{$grantHost}' IDENTIFIED BY '{$sitePassword}'");
            DB::unprepared("REVOKE ALL PRIVILEGES, GRANT OPTION FROM '{$siteUser}'@'{$grantHost}'");
            DB::unprepared("GRANT INSERT ON `{$database}`.`seteban_inscricoes` TO '{$siteUser}'@'{$grantHost}'");
            DB::unprepared('FLUSH PRIVILEGES');
        } catch (\Throwable $e) {
            $this->markTestSkipped('Conexão MySQL atual não possui permissão para provisionar usuário de teste: '.$e->getMessage());
        }

        $insertedId = null;

        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);
            $pdo = new PDO($dsn, $siteUser, $sitePassword, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            // 1. INSERT em seteban_inscricoes DEVE funcionar
            $stmt = $pdo->prepare(
                'INSERT INTO seteban_inscricoes
                    (nome, email, whatsapp, whatsapp_digits, cidade_uf, igreja, pastor, curso, modalidade, unidade, observacoes, lgpd_consentimento_em, origem)
                 VALUES
                    (:nome, :email, :whatsapp, :whatsapp_digits, :cidade_uf, :igreja, :pastor, :curso, :modalidade, :unidade, :observacoes, :lgpd_consentimento_em, :origem)'
            );

            $ok = $stmt->execute([
                'nome' => 'Candidato Teste Privilégio',
                'email' => $uniqueEmail,
                'whatsapp' => '(62) 98163-1570',
                'whatsapp_digits' => '62981631570',
                'cidade_uf' => 'Goiânia/GO',
                'igreja' => 'CBN Sede',
                'pastor' => 'Pr. Exemplo',
                'curso' => 'bacharel-livre-em-teologia',
                'modalidade' => 'Presencial',
                'unidade' => 'sede',
                'observacoes' => 'Inserido com usuário somente INSERT',
                'lgpd_consentimento_em' => '2026-12-08 14:40:00',
                'origem' => 'site-seteban',
            ]);

            $this->assertTrue($ok);
            $insertedId = (int) $pdo->lastInsertId();
            $this->assertGreaterThan(0, $insertedId);

            // Confirma pela conexão administrativa que a linha foi gravada
            $persisted = DB::table('seteban_inscricoes')->where('id', $insertedId)->first();
            $this->assertNotNull($persisted);
            $this->assertSame($uniqueEmail, $persisted->email);
            $this->assertNotNull($persisted->created_at);

            // 2. SELECT em seteban_inscricoes DEVE ser negado (MySQL error 1142)
            $this->assertCommandDenied($pdo, 'SELECT id FROM seteban_inscricoes LIMIT 1', 'SELECT');

            // 3. UPDATE em seteban_inscricoes DEVE ser negado (MySQL error 1142)
            $this->assertCommandDenied($pdo, "UPDATE seteban_inscricoes SET nome = 'Hack' WHERE id = {$insertedId}", 'UPDATE');

            // 4. DELETE em seteban_inscricoes DEVE ser negado (MySQL error 1142)
            $this->assertCommandDenied($pdo, "DELETE FROM seteban_inscricoes WHERE id = {$insertedId}", 'DELETE');

            // 5. SELECT em outra tabela do banco compartilhado (ex.: users) DEVE ser negado
            $this->assertCommandDenied($pdo, 'SELECT id FROM users LIMIT 1', 'SELECT');
        } finally {
            if ($insertedId !== null) {
                DB::table('seteban_inscricoes')->where('id', $insertedId)->delete();
            }

            DB::unprepared("DROP USER IF EXISTS '{$siteUser}'@'{$grantHost}'");
            DB::unprepared('FLUSH PRIVILEGES');
        }
    }

    private function assertCommandDenied(PDO $pdo, string $sql, string $expectedCommand): void
    {
        try {
            $pdo->exec($sql);
            $this->fail("Esperava acesso negado para {$expectedCommand}, mas a instrução foi executada.");
        } catch (PDOException $e) {
            $driverCode = $e->errorInfo[1] ?? null;
            $this->assertSame(
                1142,
                $driverCode,
                "Esperava erro MySQL 1142 ({$expectedCommand} command denied), recebeu: {$e->getMessage()}"
            );
        }
    }
}
