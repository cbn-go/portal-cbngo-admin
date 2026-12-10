<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrations_create_domain_tables(): void
    {
        $this->assertTrue(Schema::hasTable('churches'));
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('author_profiles'));
        $this->assertTrue(Schema::hasTable('notices'));
        $this->assertTrue(Schema::hasTable('articles'));
        $this->assertTrue(Schema::hasTable('news'));
        $this->assertTrue(Schema::hasTable('board_members'));
        $this->assertTrue(Schema::hasTable('documents'));
        $this->assertTrue(Schema::hasTable('banners'));
        $this->assertTrue(Schema::hasTable('social_projects'));
        $this->assertTrue(Schema::hasTable('municipalities'));
        $this->assertTrue(Schema::hasTable('municipality_indicators'));
        $this->assertTrue(Schema::hasTable('seteban_inscricoes'));
        $this->assertTrue(Schema::hasTable('seteban_inscricao_access_logs'));
        $this->assertTrue(Schema::hasTable('seteban_conteudo_versao'));
        $this->assertTrue(Schema::hasTable('seteban_conteudo_audit_logs'));
        $this->assertTrue(Schema::hasTable('seteban_midias'));
        $this->assertTrue(Schema::hasTable('seteban_unidades'));
        $this->assertTrue(Schema::hasTable('seteban_horarios'));
        $this->assertTrue(Schema::hasTable('seteban_cursos'));
        $this->assertTrue(Schema::hasTable('seteban_curso_unidade'));
        $this->assertTrue(Schema::hasTable('seteban_disciplinas'));
        $this->assertTrue(Schema::hasTable('seteban_valores'));
        $this->assertTrue(Schema::hasTable('seteban_contato'));
        $this->assertTrue(Schema::hasTable('seteban_categorias_blog'));
        $this->assertTrue(Schema::hasTable('seteban_posts'));
        $this->assertTrue(Schema::hasTable('seteban_posts_redirecionamentos'));
    }

    public function test_churches_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasColumns('churches', [
            'id',
            'name',
            'slug',
            'cnpj',
            'registration_number',
            'pastor_name',
            'municipality_id',
            'city',
            'state',
            'neighborhood',
            'zip_code',
            'address',
            'number',
            'complement',
            'latitude',
            'longitude',
            'phone',
            'cellphone',
            'email',
            'social_links',
            'service_times',
            'logo',
            'is_active',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('churches', ['city']));
        $this->assertTrue(Schema::hasIndex('churches', ['is_active']));
        $this->assertTrue(Schema::hasIndex('churches', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('churches', ['is_active', 'city']));
    }

    public function test_users_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasColumns('users', [
            'id',
            'name',
            'email',
            'email_verified_at',
            'password',
            'role',
            'can_access_seteban_inscricoes',
            'can_access_seteban_site',
            'church_id',
            'is_active',
            'remember_token',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('users', ['email'], 'unique'));
        $this->assertTrue(Schema::hasIndex('users', ['role']));
        $this->assertTrue(Schema::hasIndex('users', ['church_id']));
        $this->assertTrue(Schema::hasIndex('users', ['is_active']));
        $this->assertForeignKeyOnDelete('users', 'church_id', 'churches', 'set null');
    }

    public function test_author_profiles_columns_and_foreign_key(): void
    {
        $this->assertTrue(Schema::hasColumns('author_profiles', [
            'id',
            'user_id',
            'slug',
            'pastoral_title',
            'bio',
            'avatar',
            'social_links',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('author_profiles', ['user_id'], 'unique'));
        $this->assertTrue(Schema::hasIndex('author_profiles', ['slug'], 'unique'));
        $this->assertForeignKeyOnDelete('author_profiles', 'user_id', 'users', 'cascade');
    }

    public function test_notices_columns_indexes_and_foreign_key(): void
    {
        $this->assertTrue(Schema::hasColumns('notices', [
            'id',
            'user_id',
            'title',
            'slug',
            'content',
            'action_url',
            'action_label',
            'priority',
            'starts_at',
            'expires_at',
            'is_active',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('notices', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('notices', ['user_id']));
        $this->assertTrue(Schema::hasIndex('notices', ['priority']));
        $this->assertTrue(Schema::hasIndex('notices', ['starts_at']));
        $this->assertTrue(Schema::hasIndex('notices', ['expires_at']));
        $this->assertTrue(Schema::hasIndex('notices', ['is_active']));
        $this->assertForeignKeyOnDelete('notices', 'user_id', 'users', 'set null');
    }

    public function test_articles_columns_indexes_and_foreign_key(): void
    {
        $this->assertTrue(Schema::hasColumns('articles', [
            'id',
            'user_id',
            'title',
            'slug',
            'category',
            'excerpt',
            'content',
            'reading_time',
            'cover_image',
            'status',
            'published_at',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('articles', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('articles', ['user_id']));
        $this->assertTrue(Schema::hasIndex('articles', ['status']));
        $this->assertTrue(Schema::hasIndex('articles', ['published_at']));
        $this->assertTrue(Schema::hasIndex('articles', ['status', 'published_at']));
        $this->assertTrue(Schema::hasIndex('articles', ['category', 'status', 'published_at']));
        $this->assertForeignKeyOnDelete('articles', 'user_id', 'users', 'cascade');
    }

    public function test_news_columns_indexes_and_foreign_keys(): void
    {
        $this->assertTrue(Schema::hasColumns('news', [
            'id',
            'church_id',
            'user_id',
            'title',
            'slug',
            'category',
            'excerpt',
            'content',
            'featured_image',
            'gallery',
            'event_date',
            'is_official',
            'status',
            'published_at',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('news', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('news', ['church_id']));
        $this->assertTrue(Schema::hasIndex('news', ['user_id']));
        $this->assertTrue(Schema::hasIndex('news', ['event_date']));
        $this->assertTrue(Schema::hasIndex('news', ['is_official']));
        $this->assertTrue(Schema::hasIndex('news', ['status']));
        $this->assertTrue(Schema::hasIndex('news', ['published_at']));
        $this->assertTrue(Schema::hasIndex('news', ['status', 'published_at']));
        $this->assertTrue(Schema::hasIndex('news', ['category', 'status', 'published_at']));
        $this->assertForeignKeyOnDelete('news', 'church_id', 'churches', 'cascade');
        $this->assertForeignKeyOnDelete('news', 'user_id', 'users', 'cascade');
    }

    public function test_board_members_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasColumns('board_members', [
            'id',
            'name',
            'title',
            'role',
            'group',
            'region',
            'term_label',
            'term_starts_on',
            'term_ends_on',
            'photo',
            'position',
            'is_active',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('board_members', ['is_active', 'group', 'position']));
        $this->assertTrue(Schema::hasIndex('board_members', ['term_label']));
    }

    public function test_documents_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasColumns('documents', [
            'id',
            'title',
            'slug',
            'description',
            'category',
            'file',
            'external_url',
            'file_format',
            'position',
            'is_active',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('documents', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('documents', ['category']));
        $this->assertTrue(Schema::hasIndex('documents', ['is_active', 'position']));
    }

    public function test_banners_columns_indexes_and_foreign_key(): void
    {
        $this->assertTrue(Schema::hasColumns('banners', [
            'id',
            'user_id',
            'title',
            'tag',
            'subtitle',
            'meta',
            'image',
            'alt_text',
            'link_url',
            'link_label',
            'opens_in_new_tab',
            'position',
            'starts_at',
            'ends_at',
            'is_active',
            'is_square',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('banners', ['is_active', 'position']));
        $this->assertTrue(Schema::hasIndex('banners', ['starts_at']));
        $this->assertTrue(Schema::hasIndex('banners', ['ends_at']));
        $this->assertForeignKeyOnDelete('banners', 'user_id', 'users', 'set null');
        $this->assertFalse(Schema::hasColumn('banners', 'focal_point'));
    }

    public function test_social_projects_columns_indexes_and_foreign_keys(): void
    {
        $this->assertTrue(Schema::hasColumns('social_projects', [
            'id', 'church_id', 'user_id', 'title', 'slug', 'category', 'summary', 'description',
            'cover_image', 'gallery', 'target_audience', 'beneficiaries_count', 'city',
            'started_at', 'ended_at', 'contact_name', 'contact_phone', 'contact_email', 'how_to_help',
            'status', 'published_at', 'is_featured', 'review_notes', 'created_at', 'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('social_projects', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('social_projects', ['status', 'published_at']));
        $this->assertTrue(Schema::hasIndex('social_projects', ['category', 'status', 'published_at']));
        $this->assertTrue(Schema::hasIndex('social_projects', ['city']));
        $this->assertTrue(Schema::hasIndex('social_projects', ['is_featured']));
        $this->assertForeignKeyOnDelete('social_projects', 'church_id', 'churches', 'cascade');
        $this->assertForeignKeyOnDelete('social_projects', 'user_id', 'users', 'set null');
    }

    public function test_municipalities_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasColumns('municipalities', [
            'id',
            'ibge_code',
            'name',
            'slug',
            'normalized_name',
            'immediate_region_code',
            'immediate_region_name',
            'intermediate_region_code',
            'intermediate_region_name',
            'micro_region_name',
            'meso_region_name',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('municipalities', ['ibge_code'], 'unique'));
        $this->assertTrue(Schema::hasIndex('municipalities', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('municipalities', ['normalized_name']));
        $this->assertTrue(Schema::hasIndex('municipalities', ['immediate_region_code']));
        $this->assertTrue(Schema::hasIndex('municipalities', ['intermediate_region_code']));

        $this->assertForeignKeyOnDelete('churches', 'municipality_id', 'municipalities', 'set null');
    }

    public function test_municipality_indicators_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasColumns('municipality_indicators', [
            'id',
            'municipality_id',
            'indicator',
            'period',
            'value',
            'source',
            'fetched_at',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('municipality_indicators', ['municipality_id', 'indicator', 'period'], 'unique'));
        $this->assertTrue(Schema::hasIndex('municipality_indicators', ['indicator', 'period']));
        $this->assertForeignKeyOnDelete('municipality_indicators', 'municipality_id', 'municipalities', 'cascade');
    }

    public function test_seteban_inscricoes_columns_and_indexes(): void
    {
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
    }

    public function test_seteban_inscricao_access_logs_columns_indexes_and_foreign_keys(): void
    {
        $this->assertTrue(Schema::hasColumns('seteban_inscricao_access_logs', [
            'id',
            'inscricao_id',
            'user_id',
            'ip',
            'user_agent',
            'accessed_at',
        ]));

        $this->assertFalse(Schema::hasColumn('seteban_inscricao_access_logs', 'updated_at'));
        $this->assertTrue(Schema::hasIndex('seteban_inscricao_access_logs', ['accessed_at']));
        $this->assertTrue(Schema::hasIndex('seteban_inscricao_access_logs', ['inscricao_id', 'accessed_at']));
        $this->assertTrue(Schema::hasIndex('seteban_inscricao_access_logs', ['user_id', 'accessed_at']));
        $this->assertForeignKeyOnDelete('seteban_inscricao_access_logs', 'inscricao_id', 'seteban_inscricoes', 'cascade');
        $this->assertForeignKeyOnDelete('seteban_inscricao_access_logs', 'user_id', 'users', 'cascade');
    }

    public function test_seteban_content_foundation_tables_and_foreign_keys(): void
    {
        $this->assertTrue(Schema::hasColumns('seteban_conteudo_versao', [
            'id',
            'versao',
            'ultimo_recurso',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertForeignKeyOnDelete('seteban_conteudo_versao', 'updated_by', 'users', 'set null');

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
        $this->assertForeignKeyOnDelete('seteban_conteudo_audit_logs', 'user_id', 'users', 'set null');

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
        $this->assertForeignKeyOnDelete('seteban_midias', 'updated_by', 'users', 'set null');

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
        $this->assertForeignKeyOnDelete('seteban_unidades', 'vinculada_a', 'seteban_unidades', 'set null');
        $this->assertForeignKeyOnDelete('seteban_unidades', 'updated_by', 'users', 'set null');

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
        $this->assertForeignKeyOnDelete('seteban_horarios', 'unidade_id', 'seteban_unidades', 'cascade');
        $this->assertForeignKeyOnDelete('seteban_horarios', 'updated_by', 'users', 'set null');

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
            'exibir_valores_site',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertForeignKeyOnDelete('seteban_cursos', 'updated_by', 'users', 'set null');

        $this->assertTrue(Schema::hasColumns('seteban_curso_unidade', ['curso_id', 'unidade_id']));
        $this->assertForeignKeyOnDelete('seteban_curso_unidade', 'curso_id', 'seteban_cursos', 'cascade');
        $this->assertForeignKeyOnDelete('seteban_curso_unidade', 'unidade_id', 'seteban_unidades', 'cascade');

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
        $this->assertForeignKeyOnDelete('seteban_disciplinas', 'curso_id', 'seteban_cursos', 'cascade');
        $this->assertForeignKeyOnDelete('seteban_disciplinas', 'updated_by', 'users', 'set null');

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
        $this->assertForeignKeyOnDelete('seteban_valores', 'curso_id', 'seteban_cursos', 'cascade');
        $this->assertForeignKeyOnDelete('seteban_valores', 'unidade_id', 'seteban_unidades', 'cascade');
        $this->assertForeignKeyOnDelete('seteban_valores', 'updated_by', 'users', 'set null');

        $this->assertTrue(Schema::hasColumns('seteban_contato', [
            'id',
            'whatsapp_e164',
            'telefone_fixo',
            'email_secretaria',
            'email_inscricoes',
            'email_contato',
            'horario_atendimento',
            'instagram_url',
            'facebook_url',
            'youtube_url',
            'portal_aluno_url',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertForeignKeyOnDelete('seteban_contato', 'updated_by', 'users', 'set null');

        $this->assertTrue(Schema::hasColumns('seteban_categorias_blog', [
            'id',
            'nome',
            'slug',
            'ordem',
            'updated_by',
            'created_at',
            'updated_at',
        ]));
        $this->assertForeignKeyOnDelete('seteban_categorias_blog', 'updated_by', 'users', 'set null');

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
        $this->assertForeignKeyOnDelete('seteban_posts', 'categoria_id', 'seteban_categorias_blog', 'set null');
        $this->assertForeignKeyOnDelete('seteban_posts', 'updated_by', 'users', 'set null');

        $this->assertTrue(Schema::hasColumns('seteban_posts_redirecionamentos', [
            'id',
            'post_id',
            'slug_antigo',
            'created_at',
        ]));
        $this->assertForeignKeyOnDelete('seteban_posts_redirecionamentos', 'post_id', 'seteban_posts', 'cascade');
    }

    private function assertForeignKeyOnDelete(string $table, string $column, string $references, string $onDelete): void
    {
        /** @var list<array{columns: list<string>, foreign_table: string, on_delete: string}> $foreignKeys */
        $foreignKeys = Schema::getForeignKeys($table);

        $match = null;

        foreach ($foreignKeys as $foreignKey) {
            if ($foreignKey['columns'] === [$column] && $foreignKey['foreign_table'] === $references) {
                $match = $foreignKey;
                break;
            }
        }

        $this->assertNotNull($match);
        $this->assertIsArray($match);
        $this->assertSame($onDelete, $match['on_delete']);
    }
}
