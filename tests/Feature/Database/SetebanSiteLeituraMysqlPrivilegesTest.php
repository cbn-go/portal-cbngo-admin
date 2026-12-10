<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use PDOException;
use Tests\TestCase;

class SetebanSiteLeituraMysqlPrivilegesTest extends TestCase
{
    public function test_seteban_site_leitura_user_can_only_select_content_tables(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Validação de privilégios GRANT do usuário seteban_site_leitura requer driver MySQL.');
        }

        /** @var list<string> $contentTables */
        $contentTables = config('seteban.content_tables', []);
        $this->assertNotEmpty($contentTables);
        $this->assertContains('seteban_conteudo_versao', $contentTables);
        $this->assertContains('seteban_midias', $contentTables);
        $this->assertContains('seteban_unidades', $contentTables);
        $this->assertContains('seteban_horarios', $contentTables);
        $this->assertContains('seteban_cursos', $contentTables);
        $this->assertContains('seteban_curso_unidade', $contentTables);
        $this->assertContains('seteban_disciplinas', $contentTables);
        $this->assertContains('seteban_valores', $contentTables);
        $this->assertContains('seteban_contato', $contentTables);
        $this->assertContains('seteban_categorias_blog', $contentTables);
        $this->assertContains('seteban_posts', $contentTables);
        $this->assertContains('seteban_posts_redirecionamentos', $contentTables);

        foreach ($contentTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabela de conteúdo {$table} não existe.");
        }

        $host = (string) config('database.connections.mysql.host', '127.0.0.1');
        $port = (string) config('database.connections.mysql.port', '3306');
        $database = (string) config('database.connections.mysql.database');
        $grantHost = $host === 'localhost' ? 'localhost' : '%';
        $readUser = 'seteban_site_leitura';
        $readPassword = bin2hex(random_bytes(16));

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_]+$/', $database);

        try {
            DB::unprepared("DROP USER IF EXISTS '{$readUser}'@'{$grantHost}'");
            DB::unprepared("CREATE USER '{$readUser}'@'{$grantHost}' IDENTIFIED BY '{$readPassword}'");
            DB::unprepared("REVOKE ALL PRIVILEGES, GRANT OPTION FROM '{$readUser}'@'{$grantHost}'");

            foreach ($contentTables as $table) {
                $this->assertMatchesRegularExpression('/^seteban_[a-z0-9_]+$/', $table);
                DB::unprepared("GRANT SELECT ON `{$database}`.`{$table}` TO '{$readUser}'@'{$grantHost}'");
            }

            DB::unprepared('FLUSH PRIVILEGES');
        } catch (\Throwable $e) {
            $this->markTestSkipped('Conexão MySQL atual não possui permissão para provisionar usuário de teste: '.$e->getMessage());
        }

        $midiaId = null;
        $unidadeId = null;
        $horarioId = null;
        $cursoId = null;
        $disciplinaId = null;
        $valorId = null;
        $insertedContato = false;
        $categoriaBlogId = null;
        $postId = null;
        $redirecionamentoId = null;

        try {
            $midiaId = DB::table('seteban_midias')->insertGetId([
                'titulo' => 'Teste Leitura MySQL',
                'pasta' => 'geral',
                'caminho' => 'midias/teste-leitura-1600.webp',
                'caminho_original' => 'midias/teste-leitura.jpg',
                'texto_alternativo' => 'Imagem de teste de leitura do site',
                'largura' => 800,
                'altura' => 600,
                'mime_type' => 'image/webp',
                'tamanho_bytes' => 12345,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $unidadeSlug = 'priv-test-'.bin2hex(random_bytes(4));
            $unidadeId = DB::table('seteban_unidades')->insertGetId([
                'slug' => $unidadeSlug,
                'nome' => 'Unidade Teste Privilégio',
                'tipo' => 'extensao',
                'logradouro' => 'Rua Teste, nº 10',
                'cidade' => 'Goiânia',
                'uf' => 'GO',
                'ordem' => 99,
                'ativa' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $horarioId = DB::table('seteban_horarios')->insertGetId([
                'unidade_id' => $unidadeId,
                'tipo' => 'aula',
                'dias_semana' => json_encode(['seg', 'qua']),
                'hora_inicio' => '19:30',
                'hora_fim' => '21:00',
                'ordem' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $cursoSlug = 'priv-curso-'.bin2hex(random_bytes(4));
            $cursoId = DB::table('seteban_cursos')->insertGetId([
                'slug' => $cursoSlug,
                'nome' => 'Curso Teste Privilégio',
                'modalidade' => 'Presencial',
                'inclui_projeto_final' => false,
                'ordem' => 99,
                'ativo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('seteban_curso_unidade')->insert([
                'curso_id' => $cursoId,
                'unidade_id' => $unidadeId,
            ]);

            $disciplinaId = DB::table('seteban_disciplinas')->insertGetId([
                'curso_id' => $cursoId,
                'semestre' => 1,
                'ordem' => 1,
                'nome' => 'Disciplina Teste Privilégio',
                'tipo' => 'disciplina',
                'carga_horaria' => 40,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $valorId = DB::table('seteban_valores')->insertGetId([
                'curso_id' => $cursoId,
                'unidade_id' => $unidadeId,
                'descricao' => 'Mensalidade Teste',
                'valor_centavos' => 15000,
                'parcelas' => 12,
                'vigencia_inicio' => '2026-01-01',
                'ordem' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (! DB::table('seteban_contato')->where('id', 1)->exists()) {
                DB::table('seteban_contato')->insert([
                    'id' => 1,
                    'whatsapp_e164' => '+5562981631570',
                    'email_secretaria' => 'secretaria@setebango.com.br',
                    'email_inscricoes' => 'secretaria@setebango.com.br',
                    'email_contato' => 'secretaria@setebango.com.br',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $insertedContato = true;
            }

            $catSlug = 'priv-cat-'.bin2hex(random_bytes(4));
            $categoriaBlogId = DB::table('seteban_categorias_blog')->insertGetId([
                'nome' => 'Categoria Teste',
                'slug' => $catSlug,
                'ordem' => 99,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $postSlug = 'priv-post-'.bin2hex(random_bytes(4));
            $postId = DB::table('seteban_posts')->insertGetId([
                'categoria_id' => $categoriaBlogId,
                'titulo' => 'Post Teste Privilégio',
                'slug' => $postSlug,
                'corpo' => '<p>Conteúdo de teste</p>',
                'autor_nome' => 'Secretaria',
                'status' => 'publicado',
                'publicado_em' => now(),
                'primeira_publicacao_em' => now(),
                'destaque_home' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $oldSlug = 'priv-old-'.bin2hex(random_bytes(4));
            $redirecionamentoId = DB::table('seteban_posts_redirecionamentos')->insertGetId([
                'post_id' => $postId,
                'slug_antigo' => $oldSlug,
                'created_at' => now(),
            ]);

            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);
            $pdo = new PDO($dsn, $readUser, $readPassword, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            // 1. SELECT permitido em todas as tabelas de conteúdo
            $versaoRow = $pdo->query('SELECT id, versao FROM seteban_conteudo_versao WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($versaoRow);
            $this->assertGreaterThanOrEqual(1, (int) $versaoRow['versao']);

            $midiaStmt = $pdo->prepare('SELECT id, caminho, texto_alternativo, largura, altura FROM seteban_midias WHERE id = :id');
            $midiaStmt->execute(['id' => $midiaId]);
            $midiaRow = $midiaStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($midiaRow);
            $this->assertSame('midias/teste-leitura-1600.webp', $midiaRow['caminho']);

            $unidadeStmt = $pdo->prepare('SELECT id, slug, nome, ativa FROM seteban_unidades WHERE id = :id');
            $unidadeStmt->execute(['id' => $unidadeId]);
            $unidadeRow = $unidadeStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($unidadeRow);
            $this->assertSame($unidadeSlug, $unidadeRow['slug']);

            $horarioStmt = $pdo->prepare('SELECT id, tipo, hora_inicio, hora_fim FROM seteban_horarios WHERE id = :id');
            $horarioStmt->execute(['id' => $horarioId]);
            $horarioRow = $horarioStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($horarioRow);
            $this->assertSame('19:30', $horarioRow['hora_inicio']);

            $cursoStmt = $pdo->prepare('SELECT id, slug, nome FROM seteban_cursos WHERE id = :id');
            $cursoStmt->execute(['id' => $cursoId]);
            $cursoRow = $cursoStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($cursoRow);
            $this->assertSame($cursoSlug, $cursoRow['slug']);

            $pivotStmt = $pdo->prepare('SELECT curso_id, unidade_id FROM seteban_curso_unidade WHERE curso_id = :curso_id');
            $pivotStmt->execute(['curso_id' => $cursoId]);
            $pivotRow = $pivotStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($pivotRow);
            $this->assertSame($unidadeId, (int) $pivotRow['unidade_id']);

            $discStmt = $pdo->prepare('SELECT id, nome, carga_horaria FROM seteban_disciplinas WHERE id = :id');
            $discStmt->execute(['id' => $disciplinaId]);
            $discRow = $discStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($discRow);
            $this->assertSame(40, (int) $discRow['carga_horaria']);

            $valorStmt = $pdo->prepare('SELECT id, descricao, valor_centavos FROM seteban_valores WHERE id = :id');
            $valorStmt->execute(['id' => $valorId]);
            $valorRow = $valorStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($valorRow);
            $this->assertSame(15000, (int) $valorRow['valor_centavos']);

            $contatoRow = $pdo->query('SELECT id, whatsapp_e164, email_secretaria FROM seteban_contato WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($contatoRow);
            $this->assertSame(1, (int) $contatoRow['id']);

            $catStmt = $pdo->prepare('SELECT id, slug FROM seteban_categorias_blog WHERE id = :id');
            $catStmt->execute(['id' => $categoriaBlogId]);
            $catRow = $catStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($catRow);
            $this->assertSame($catSlug, $catRow['slug']);

            $postStmt = $pdo->prepare('SELECT id, slug, status FROM seteban_posts WHERE id = :id');
            $postStmt->execute(['id' => $postId]);
            $postRow = $postStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($postRow);
            $this->assertSame($postSlug, $postRow['slug']);

            $redirStmt = $pdo->prepare('SELECT id, slug_antigo FROM seteban_posts_redirecionamentos WHERE id = :id');
            $redirStmt->execute(['id' => $redirecionamentoId]);
            $redirRow = $redirStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($redirRow);
            $this->assertSame($oldSlug, $redirRow['slug_antigo']);

            // 2. INSERT, UPDATE e DELETE NEGADOS nas tabelas de conteúdo
            $this->assertCommandDenied(
                $pdo,
                'INSERT INTO seteban_conteudo_versao (id, versao) VALUES (2, 1)',
                'INSERT em seteban_conteudo_versao'
            );
            $this->assertCommandDenied(
                $pdo,
                'UPDATE seteban_conteudo_versao SET versao = 999 WHERE id = 1',
                'UPDATE em seteban_conteudo_versao'
            );
            $this->assertCommandDenied(
                $pdo,
                'DELETE FROM seteban_conteudo_versao WHERE id = 1',
                'DELETE em seteban_conteudo_versao'
            );

            $this->assertCommandDenied(
                $pdo,
                "INSERT INTO seteban_midias (pasta, caminho, texto_alternativo, largura, altura, mime_type, tamanho_bytes) VALUES ('geral', 'a.webp', 'alt', 400, 300, 'image/webp', 100)",
                'INSERT em seteban_midias'
            );
            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_midias SET titulo = 'Hack' WHERE id = {$midiaId}",
                'UPDATE em seteban_midias'
            );
            $this->assertCommandDenied(
                $pdo,
                "DELETE FROM seteban_midias WHERE id = {$midiaId}",
                'DELETE em seteban_midias'
            );

            $this->assertCommandDenied(
                $pdo,
                "INSERT INTO seteban_unidades (slug, nome, tipo, logradouro, cidade, uf, ordem, ativa) VALUES ('hack', 'Hack', 'extensao', 'Rua 1', 'Goiânia', 'GO', 1, 1)",
                'INSERT em seteban_unidades'
            );
            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_unidades SET nome = 'Hack' WHERE id = {$unidadeId}",
                'UPDATE em seteban_unidades'
            );
            $this->assertCommandDenied(
                $pdo,
                "DELETE FROM seteban_unidades WHERE id = {$unidadeId}",
                'DELETE em seteban_unidades'
            );

            $this->assertCommandDenied(
                $pdo,
                "INSERT INTO seteban_horarios (unidade_id, tipo, dias_semana, hora_inicio, hora_fim, ordem) VALUES ({$unidadeId}, 'aula', '[\"sex\"]', '19:00', '20:00', 2)",
                'INSERT em seteban_horarios'
            );
            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_horarios SET observacao = 'Hack' WHERE id = {$horarioId}",
                'UPDATE em seteban_horarios'
            );
            $this->assertCommandDenied(
                $pdo,
                "DELETE FROM seteban_horarios WHERE id = {$horarioId}",
                'DELETE em seteban_horarios'
            );

            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_cursos SET nome = 'Hack' WHERE id = {$cursoId}",
                'UPDATE em seteban_cursos'
            );
            $this->assertCommandDenied(
                $pdo,
                "DELETE FROM seteban_curso_unidade WHERE curso_id = {$cursoId}",
                'DELETE em seteban_curso_unidade'
            );
            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_disciplinas SET nome = 'Hack' WHERE id = {$disciplinaId}",
                'UPDATE em seteban_disciplinas'
            );
            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_valores SET valor_centavos = 1 WHERE id = {$valorId}",
                'UPDATE em seteban_valores'
            );
            $this->assertCommandDenied(
                $pdo,
                "DELETE FROM seteban_valores WHERE id = {$valorId}",
                'DELETE em seteban_valores'
            );
            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_contato SET email_inscricoes = 'hack@evil.test' WHERE id = 1",
                'UPDATE em seteban_contato'
            );
            $this->assertCommandDenied(
                $pdo,
                'DELETE FROM seteban_contato WHERE id = 1',
                'DELETE em seteban_contato'
            );
            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_categorias_blog SET nome = 'Hack' WHERE id = {$categoriaBlogId}",
                'UPDATE em seteban_categorias_blog'
            );
            $this->assertCommandDenied(
                $pdo,
                "UPDATE seteban_posts SET titulo = 'Hack' WHERE id = {$postId}",
                'UPDATE em seteban_posts'
            );
            $this->assertCommandDenied(
                $pdo,
                "DELETE FROM seteban_posts_redirecionamentos WHERE id = {$redirecionamentoId}",
                'DELETE em seteban_posts_redirecionamentos'
            );

            // 3. Acesso NEGADO em seteban_inscricoes, logs internos e tabelas do painel
            $this->assertCommandDenied($pdo, 'SELECT id FROM seteban_inscricoes LIMIT 1', 'SELECT em seteban_inscricoes');
            $this->assertCommandDenied(
                $pdo,
                "INSERT INTO seteban_inscricoes (nome, email, whatsapp, whatsapp_digits, curso, unidade, lgpd_consentimento_em, origem) VALUES ('x', 'x@x.com', '62999999999', '62999999999', 'curso', 'sede', NOW(), 'site')",
                'INSERT em seteban_inscricoes'
            );
            $this->assertCommandDenied($pdo, 'SELECT id FROM seteban_inscricao_access_logs LIMIT 1', 'SELECT em seteban_inscricao_access_logs');
            $this->assertCommandDenied($pdo, 'SELECT id FROM seteban_conteudo_audit_logs LIMIT 1', 'SELECT em seteban_conteudo_audit_logs');
            $this->assertCommandDenied($pdo, 'SELECT id FROM users LIMIT 1', 'SELECT em users');
        } finally {
            if ($redirecionamentoId !== null) {
                DB::table('seteban_posts_redirecionamentos')->where('id', $redirecionamentoId)->delete();
            }

            if ($postId !== null) {
                DB::table('seteban_posts')->where('id', $postId)->delete();
            }

            if ($categoriaBlogId !== null) {
                DB::table('seteban_categorias_blog')->where('id', $categoriaBlogId)->delete();
            }

            if ($insertedContato) {
                DB::table('seteban_contato')->where('id', 1)->delete();
            }

            if ($valorId !== null) {
                DB::table('seteban_valores')->where('id', $valorId)->delete();
            }

            if ($disciplinaId !== null) {
                DB::table('seteban_disciplinas')->where('id', $disciplinaId)->delete();
            }

            if ($cursoId !== null) {
                DB::table('seteban_curso_unidade')->where('curso_id', $cursoId)->delete();
                DB::table('seteban_cursos')->where('id', $cursoId)->delete();
            }

            if ($horarioId !== null) {
                DB::table('seteban_horarios')->where('id', $horarioId)->delete();
            }

            if ($unidadeId !== null) {
                DB::table('seteban_unidades')->where('id', $unidadeId)->delete();
            }

            if ($midiaId !== null) {
                DB::table('seteban_midias')->where('id', $midiaId)->delete();
            }

            DB::unprepared("DROP USER IF EXISTS '{$readUser}'@'{$grantHost}'");
            DB::unprepared('FLUSH PRIVILEGES');
        }
    }

    private function assertCommandDenied(PDO $pdo, string $sql, string $context): void
    {
        try {
            $pdo->exec($sql);
            $this->fail("Esperava acesso negado para {$context}, mas a instrução foi executada.");
        } catch (PDOException $e) {
            $driverCode = $e->errorInfo[1] ?? null;
            $this->assertSame(
                1142,
                $driverCode,
                "Esperava erro MySQL 1142 ({$context}), recebeu: {$e->getMessage()}"
            );
        }
    }
}
