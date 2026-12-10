<?php

namespace Tests\Feature\Database;

use App\Models\SetebanCategoriaBlog;
use Database\Seeders\SetebanCategoriaBlogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SetebanBlogMigrationAndSeederTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_CATEGORIAS = 'migrations/2026_12_10_100000_create_seteban_categorias_blog_table.php';

    private const MIGRATION_POSTS = 'migrations/2026_12_10_100100_create_seteban_posts_table.php';

    private const MIGRATION_REDIRECIONAMENTOS = 'migrations/2026_12_10_100200_create_seteban_posts_redirecionamentos_table.php';

    public function test_migrations_create_tables_columns_indexes_and_roll_back_cleanly(): void
    {
        $this->assertTrue(Schema::hasTable('seteban_categorias_blog'));
        $this->assertTrue(Schema::hasColumns('seteban_categorias_blog', [
            'id',
            'nome',
            'slug',
            'ordem',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertTrue(Schema::hasIndex('seteban_categorias_blog', ['slug'], 'unique'));

        $this->assertTrue(Schema::hasTable('seteban_posts'));
        $this->assertTrue(Schema::hasColumns('seteban_posts', [
            'id',
            'categoria_id',
            'titulo',
            'slug',
            'resumo',
            'corpo',
            'capa_caminho',
            'capa_original',
            'capa_alt',
            'capa_largura',
            'capa_altura',
            'autor_nome',
            'status',
            'publicado_em',
            'primeira_publicacao_em',
            'seo_titulo',
            'seo_descricao',
            'destaque_home',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertTrue(Schema::hasIndex('seteban_posts', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('seteban_posts', ['status', 'publicado_em']));

        $this->assertTrue(Schema::hasTable('seteban_posts_redirecionamentos'));
        $this->assertTrue(Schema::hasColumns('seteban_posts_redirecionamentos', [
            'id',
            'post_id',
            'slug_antigo',
            'created_at',
        ]));
        $this->assertTrue(Schema::hasIndex('seteban_posts_redirecionamentos', ['slug_antigo'], 'unique'));

        $redirDown = false;
        $postsDown = false;
        $catsDown = false;

        try {
            $this->runMigrationMethod(self::MIGRATION_REDIRECIONAMENTOS, 'down');
            $redirDown = true;
            $this->assertFalse(Schema::hasTable('seteban_posts_redirecionamentos'));

            $this->runMigrationMethod(self::MIGRATION_POSTS, 'down');
            $postsDown = true;
            $this->assertFalse(Schema::hasTable('seteban_posts'));

            $this->runMigrationMethod(self::MIGRATION_CATEGORIAS, 'down');
            $catsDown = true;
            $this->assertFalse(Schema::hasTable('seteban_categorias_blog'));

            $this->runMigrationMethod(self::MIGRATION_CATEGORIAS, 'up');
            $catsDown = false;
            $this->assertTrue(Schema::hasTable('seteban_categorias_blog'));

            $this->runMigrationMethod(self::MIGRATION_POSTS, 'up');
            $postsDown = false;
            $this->assertTrue(Schema::hasTable('seteban_posts'));

            $this->runMigrationMethod(self::MIGRATION_REDIRECIONAMENTOS, 'up');
            $redirDown = false;
            $this->assertTrue(Schema::hasTable('seteban_posts_redirecionamentos'));
        } finally {
            if ($catsDown) {
                $this->runMigrationMethod(self::MIGRATION_CATEGORIAS, 'up');
            }
            if ($postsDown) {
                $this->runMigrationMethod(self::MIGRATION_POSTS, 'up');
            }
            if ($redirDown) {
                $this->runMigrationMethod(self::MIGRATION_REDIRECIONAMENTOS, 'up');
            }
        }
    }

    public function test_category_seeder_creates_four_initial_categories_and_is_idempotent(): void
    {
        $this->seed(SetebanCategoriaBlogSeeder::class);

        $categorias = SetebanCategoriaBlog::query()->ordenadas()->get();
        $this->assertCount(4, $categorias);
        $this->assertSame(['avisos', 'eventos', 'artigos', 'formaturas'], $categorias->pluck('slug')->all());
        $this->assertSame(['Avisos', 'Eventos', 'Artigos', 'Formaturas'], $categorias->pluck('nome')->all());

        // Idempotente sem sobrescrever edições
        $categorias[0]->update(['nome' => 'Avisos Importantes']);
        $this->seed(SetebanCategoriaBlogSeeder::class);

        $this->assertDatabaseCount('seteban_categorias_blog', 4);
        $this->assertSame('Avisos Importantes', $categorias[0]->fresh()?->nome);
    }

    private function runMigrationMethod(string $relativePath, string $method): void
    {
        $migration = require database_path($relativePath);
        $callback = [$migration, $method];
        $this->assertTrue(is_callable($callback), "Método {$method} não encontrado em {$relativePath}.");
        $callback();
    }
}
