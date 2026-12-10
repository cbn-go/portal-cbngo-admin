<?php

namespace Tests\Feature\Filament;

use App\Enums\SetebanPostStatus;
use App\Enums\UserRole;
use App\Filament\Resources\SetebanCategoriaBlogResource\Pages\CreateSetebanCategoriaBlog;
use App\Filament\Resources\SetebanCategoriaBlogResource\Pages\ListSetebanCategoriasBlog;
use App\Filament\Resources\SetebanPostResource;
use App\Filament\Resources\SetebanPostResource\Pages\CreateSetebanPost;
use App\Filament\Resources\SetebanPostResource\Pages\EditSetebanPost;
use App\Models\SetebanCategoriaBlog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanPost;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanBlogResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_rbac_allows_editor_and_super_admin_and_denies_other_roles(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $superAdmin = User::factory()->create([
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->actingAs($editor)
            ->get('/admin/seteban/site/blog')
            ->assertSuccessful()
            ->assertSee('SETEBAN — Site')
            ->assertSee('Blog');

        $this->actingAs($editor)
            ->get('/admin/seteban/site/blog-categorias')
            ->assertSuccessful();

        $this->actingAs($superAdmin)
            ->get('/admin/seteban/site/blog')
            ->assertSuccessful();

        foreach ([UserRole::SETEBAN_SECRETARY, UserRole::CONVENTION_EDITOR, UserRole::MINISTER, UserRole::AUTHOR] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'can_access_seteban_site' => false,
                'is_active' => true,
            ]);

            $this->actingAs($user)->get('/admin/seteban/site/blog')->assertForbidden();
            $this->actingAs($user)->get('/admin/seteban/site/blog-categorias')->assertForbidden();
        }
    }

    public function test_editor_can_manage_posts_with_cover_sanitization_preview_and_seo_limits(): void
    {
        Storage::fake('seteban');

        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $categoria = SetebanCategoriaBlog::factory()->create([
            'nome' => 'Eventos',
            'slug' => 'eventos',
        ]);

        $this->actingAs($editor);
        $initialVersion = SetebanConteudoVersao::currentVersion();

        // 1. Valida limites de SEO, resumo, agendado sem data e capa sem alt
        Livewire::test(CreateSetebanPost::class)
            ->fillForm([
                'titulo' => 'Post Inválido',
                'slug' => 'post-invalido',
                'resumo' => str_repeat('r', 165),
                'corpo' => '<p>Texto</p>',
                'autor_nome' => 'Secretaria SETEBAN',
                'status' => SetebanPostStatus::AGENDADO->value,
                'publicado_em' => null,
                'seo_titulo' => str_repeat('t', 65),
                'seo_descricao' => str_repeat('d', 160),
                'capa_original' => UploadedFile::fake()->image('capa.jpg', 800, 600),
                'capa_alt' => '   ',
            ])
            ->call('create')
            ->assertHasFormErrors([
                'resumo',
                'publicado_em',
                'seo_titulo',
                'seo_descricao',
                'capa_alt',
            ]);

        // 2. Cria rascunho válido com capa (> 1600px) e HTML contendo script (deve ser sanitizado)
        Livewire::test(CreateSetebanPost::class)
            ->fillForm([
                'titulo' => 'Aula Inaugural 2027',
                'slug' => 'aula-inaugural-2027',
                'categoria_id' => $categoria->id,
                'resumo' => 'Confira a programação da aula inaugural do primeiro semestre.',
                'corpo' => '<h2>Programação</h2><p onclick="alert(1)">Venha participar!</p><script>alert(2)</script>',
                'capa_original' => UploadedFile::fake()->image('inaugural.jpg', 2400, 1200),
                'capa_alt' => 'Auditório da sede do SETEBAN-GO preparado para a aula inaugural',
                'autor_nome' => 'Coordenação Acadêmica',
                'status' => SetebanPostStatus::RASCUNHO->value,
                'seo_titulo' => 'Aula Inaugural 2027 no SETEBAN-GO',
                'seo_descricao' => 'Programação completa da aula inaugural 2027 do Seminário Teológico Batista Nacional de Goiás.',
                'destaque_home' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        /** @var SetebanPost $post */
        $post = SetebanPost::query()->where('slug', 'aula-inaugural-2027')->firstOrFail();
        $this->assertSame(1600, $post->capa_largura);
        $this->assertSame(800, $post->capa_altura);
        $this->assertNotNull($post->capa_caminho);
        Storage::disk('seteban')->assertExists((string) $post->capa_caminho);
        $this->assertStringNotContainsString('<script', $post->corpo);
        $this->assertStringNotContainsString('onclick', $post->corpo);
        $this->assertSame($editor->id, $post->updated_by);
        $this->assertSame($initialVersion + 1, SetebanConteudoVersao::currentVersion());

        // 3. Slug duplicado é recusado
        Livewire::test(CreateSetebanPost::class)
            ->fillForm([
                'titulo' => 'Outro Post',
                'slug' => 'aula-inaugural-2027',
                'corpo' => '<p>Conteúdo</p>',
                'autor_nome' => 'Equipe',
                'status' => SetebanPostStatus::RASCUNHO->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        // 4. Em rascunho, slug ainda é editável e botão Pré-visualizar aparece com link assinado
        Livewire::test(EditSetebanPost::class, ['record' => $post->getRouteKey()])
            ->assertFormFieldIsEnabled('slug')
            ->assertActionExists('preview')
            ->fillForm([
                'slug' => 'aula-inaugural-2027-goiania',
                'status' => SetebanPostStatus::PUBLICADO->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $post->refresh();
        $this->assertSame('aula-inaugural-2027-goiania', $post->slug);
        $this->assertSame(SetebanPostStatus::PUBLICADO, $post->status);
        $this->assertTrue($post->foiPublicada());

        // 5. Após publicado, campo slug fica desabilitado na edição e página renderiza botão Pré-visualizar
        Livewire::test(EditSetebanPost::class, ['record' => $post->getRouteKey()])
            ->assertFormFieldIsDisabled('slug');

        $this->actingAs($editor)
            ->get(SetebanPostResource::getUrl('edit', ['record' => $post], panel: 'admin'))
            ->assertSuccessful()
            ->assertSee('Pré-visualizar');
    }

    public function test_editor_can_create_and_reorder_blog_categories(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $this->actingAs($editor);

        Livewire::test(CreateSetebanCategoriaBlog::class)
            ->fillForm([
                'nome' => 'Avisos',
                'slug' => 'avisos',
                'ordem' => 1,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $cat1 = SetebanCategoriaBlog::query()->where('slug', 'avisos')->firstOrFail();
        $cat2 = SetebanCategoriaBlog::factory()->create(['nome' => 'Formaturas', 'slug' => 'formaturas', 'ordem' => 2]);

        $versionBefore = SetebanConteudoVersao::currentVersion();

        Livewire::test(ListSetebanCategoriasBlog::class)
            ->call('reorderTable', [(string) $cat2->id, (string) $cat1->id]);

        $cat1->refresh();
        $cat2->refresh();
        $this->assertSame(1, $cat2->ordem);
        $this->assertSame(2, $cat1->ordem);
        $this->assertSame($versionBefore + 1, SetebanConteudoVersao::currentVersion());
    }
}
