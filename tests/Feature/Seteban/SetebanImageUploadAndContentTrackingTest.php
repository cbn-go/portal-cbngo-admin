<?php

namespace Tests\Feature\Seteban;

use App\Enums\UserRole;
use App\Filament\Resources\SetebanMidiaResource\Pages\CreateSetebanMidia;
use App\Filament\Resources\SetebanMidiaResource\Pages\EditSetebanMidia;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanMidia;
use App\Models\User;
use App\Services\Seteban\SetebanImageService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanImageUploadAndContentTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_seteban_disk_is_configured_with_public_visibility_and_stable_url(): void
    {
        $diskConfig = config('filesystems.disks.seteban');

        $this->assertIsArray($diskConfig);
        $this->assertSame('local', $diskConfig['driver']);
        $this->assertSame('public', $diskConfig['visibility']);
        $this->assertStringEndsWith('/storage/seteban', (string) $diskConfig['url']);

        $service = app(SetebanImageService::class);
        $this->assertSame('seteban', $service->diskName());
        $this->assertStringEndsWith('/storage/seteban/midias/campus-1600.webp', $service->publicUrl('midias/campus-1600.webp'));
    }

    public function test_image_service_resizes_large_images_to_max_1600px_without_upscaling_smaller_ones(): void
    {
        Storage::fake('seteban');
        $service = app(SetebanImageService::class);

        // 1. Paisagem 2400x1200 -> 1600x800 WebP
        $landscapeFile = UploadedFile::fake()->image('fachada.jpg', 2400, 1200);
        $landscape = $service->processUploadedFile($landscapeFile, 'Fachada da sede do SETEBAN-GO em Goiânia');

        $this->assertSame(1600, $landscape->largura);
        $this->assertSame(800, $landscape->altura);
        $this->assertSame('image/webp', $landscape->mimeType);
        $this->assertGreaterThan(0, $landscape->tamanhoBytes);
        $this->assertStringEndsWith('-1600.webp', $landscape->caminho);
        Storage::disk('seteban')->assertExists($landscape->caminho);
        Storage::disk('seteban')->assertExists($landscape->caminhoOriginal);

        $info = getimagesizefromstring((string) Storage::disk('seteban')->get($landscape->caminho));
        $this->assertIsArray($info);
        $this->assertSame(1600, $info[0]);
        $this->assertSame(800, $info[1]);
        $this->assertSame('image/webp', $info['mime']);

        // 2. Retrato 1200x2400 -> 800x1600 WebP
        $portraitFile = UploadedFile::fake()->image('cartaz.png', 1200, 2400);
        $portrait = $service->processUploadedFile($portraitFile, 'Cartaz vertical do curso de teologia');

        $this->assertSame(800, $portrait->largura);
        $this->assertSame(1600, $portrait->altura);
        Storage::disk('seteban')->assertExists($portrait->caminho);

        // 3. Imagem menor que 1600px (800x600) NÃO é ampliada
        $smallFile = UploadedFile::fake()->image('biblioteca.jpg', 800, 600);
        $small = $service->processUploadedFile($smallFile, 'Sala da biblioteca do seminário');

        $this->assertSame(800, $small->largura);
        $this->assertSame(600, $small->altura);
    }

    public function test_image_service_rejects_invalid_files_undersized_images_oversized_files_and_missing_alt_text(): void
    {
        Storage::fake('seteban');
        $service = app(SetebanImageService::class);

        // 1. Sem texto alternativo (vazio ou espaços)
        $validImage = UploadedFile::fake()->image('ok.jpg', 800, 600);
        try {
            $service->processUploadedFile($validImage, '   ');
            $this->fail('Esperava ValidationException para texto alternativo vazio.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('texto_alternativo', $e->errors());
        }

        // 2. Arquivo não-imagem (PDF)
        $pdfFile = UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf');
        try {
            $service->processUploadedFile($pdfFile, 'Descrição válida do arquivo');
            $this->fail('Esperava ValidationException para arquivo PDF.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('arquivo', $e->errors());
        }

        // 3. Arquivo disfarçado de .jpg mas com conteúdo inválido (não é imagem real)
        $fakeJpg = UploadedFile::fake()->createWithContent('malicioso.jpg', '<?php echo "hack"; ?>');
        try {
            $service->processUploadedFile($fakeJpg, 'Descrição válida da imagem');
            $this->fail('Esperava ValidationException para arquivo .jpg com conteúdo inválido.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('arquivo', $e->errors());
        }

        // 4. Dimensões abaixo do mínimo (300x200 < 400x300)
        $tinyImage = UploadedFile::fake()->image('pequena.jpg', 300, 200);
        try {
            $service->processUploadedFile($tinyImage, 'Foto muito pequena para o site');
            $this->fail('Esperava ValidationException para imagem abaixo das dimensões mínimas.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('arquivo', $e->errors());
        }

        // 5. Tamanho acima do limite (5120 KB)
        $hugeImage = UploadedFile::fake()->image('pesada.jpg', 800, 600)->size(6000);
        try {
            $service->processUploadedFile($hugeImage, 'Imagem acima do limite permitido');
            $this->fail('Esperava ValidationException para imagem acima do tamanho máximo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('arquivo', $e->errors());
        }
    }

    public function test_filament_upload_rejects_invalid_file_and_missing_alt_text_and_persists_valid_upload_with_audit_and_version_bump(): void
    {
        Storage::fake('seteban');

        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $this->actingAs($editor);

        $initialVersion = SetebanConteudoVersao::currentVersion();

        // 1. Recusa upload sem texto alternativo
        Livewire::test(CreateSetebanMidia::class)
            ->fillForm([
                'titulo' => 'Sem alt',
                'pasta' => 'unidades',
                'caminho_original' => UploadedFile::fake()->image('unidade.jpg', 800, 600),
                'texto_alternativo' => '',
            ])
            ->call('create')
            ->assertHasFormErrors(['texto_alternativo' => 'required']);

        // 2. Recusa texto alternativo contendo apenas espaços
        Livewire::test(CreateSetebanMidia::class)
            ->fillForm([
                'titulo' => 'Alt em branco',
                'pasta' => 'unidades',
                'caminho_original' => UploadedFile::fake()->image('unidade2.jpg', 800, 600),
                'texto_alternativo' => '     ',
            ])
            ->call('create')
            ->assertHasFormErrors(['texto_alternativo']);

        // 3. Recusa arquivo inválido (PDF)
        Livewire::test(CreateSetebanMidia::class)
            ->fillForm([
                'titulo' => 'Arquivo inválido',
                'pasta' => 'geral',
                'caminho_original' => UploadedFile::fake()->create('invalido.pdf', 50, 'application/pdf'),
                'texto_alternativo' => 'Descrição válida para teste de upload',
            ])
            ->call('create')
            ->assertHasFormErrors(['caminho_original']);

        // 4. Recusa imagem abaixo das dimensões mínimas
        Livewire::test(CreateSetebanMidia::class)
            ->fillForm([
                'titulo' => 'Imagem pequena',
                'pasta' => 'geral',
                'caminho_original' => UploadedFile::fake()->image('mini.jpg', 200, 150),
                'texto_alternativo' => 'Descrição válida para teste de dimensões',
            ])
            ->call('create')
            ->assertHasFormErrors(['caminho_original']);

        $this->assertDatabaseCount('seteban_midias', 0);
        $this->assertSame($initialVersion, SetebanConteudoVersao::currentVersion());

        // 5. Upload válido redimensiona para até 1600px, guarda largura/altura, grava auditoria e incrementa versão
        Livewire::test(CreateSetebanMidia::class)
            ->fillForm([
                'titulo' => 'Sede SETEBAN',
                'pasta' => 'unidades',
                'caminho_original' => UploadedFile::fake()->image('sede-goiania.jpg', 2000, 1000),
                'texto_alternativo' => 'Prédio da sede do SETEBAN-GO em Goiânia',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $midia = SetebanMidia::query()->first();
        $this->assertNotNull($midia);
        $this->assertSame('Sede SETEBAN', $midia->titulo);
        $this->assertSame('Prédio da sede do SETEBAN-GO em Goiânia', $midia->texto_alternativo);
        $this->assertSame(1600, $midia->largura);
        $this->assertSame(800, $midia->altura);
        $this->assertSame('image/webp', $midia->mime_type);
        $this->assertSame($editor->id, $midia->updated_by);
        Storage::disk('seteban')->assertExists($midia->caminho);
        $this->assertStringContainsString('/storage/seteban/', $midia->urlPublica());

        $versionAfterCreate = SetebanConteudoVersao::currentVersion();
        $this->assertSame($initialVersion + 1, $versionAfterCreate);

        $createLog = SetebanConteudoAuditLog::query()
            ->where('recurso', 'seteban_midias')
            ->where('registro_id', $midia->id)
            ->where('acao', 'created')
            ->first();
        $this->assertNotNull($createLog);
        $this->assertSame($editor->id, $createLog->user_id);

        // 6. Edição altera texto_alternativo, grava diff na auditoria e incrementa versão
        Livewire::test(EditSetebanMidia::class, ['record' => $midia->getRouteKey()])
            ->fillForm([
                'texto_alternativo' => 'Fachada atualizada da sede do SETEBAN-GO',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $midia->refresh();
        $this->assertSame('Fachada atualizada da sede do SETEBAN-GO', $midia->texto_alternativo);
        $this->assertSame($versionAfterCreate + 1, SetebanConteudoVersao::currentVersion());

        $updateLog = SetebanConteudoAuditLog::query()
            ->where('recurso', 'seteban_midias')
            ->where('registro_id', $midia->id)
            ->where('acao', 'updated')
            ->first();
        $this->assertNotNull($updateLog);
        $this->assertSame('Prédio da sede do SETEBAN-GO em Goiânia', $updateLog->valores_anteriores['texto_alternativo'] ?? null);
        $this->assertSame('Fachada atualizada da sede do SETEBAN-GO', $updateLog->valores_novos['texto_alternativo'] ?? null);

        // 7. Exclusão remove arquivos do disco, grava log deleted e incrementa versão
        $storedPath = $midia->caminho;
        $storedOriginal = $midia->caminho_original;

        $midia->delete();

        Storage::disk('seteban')->assertMissing($storedPath);
        if ($storedOriginal !== null) {
            Storage::disk('seteban')->assertMissing($storedOriginal);
        }

        $this->assertSame($versionAfterCreate + 2, SetebanConteudoVersao::currentVersion());
        $this->assertDatabaseHas('seteban_conteudo_audit_logs', [
            'recurso' => 'seteban_midias',
            'registro_id' => $midia->id,
            'acao' => 'deleted',
            'user_id' => $editor->id,
        ]);
    }
}
