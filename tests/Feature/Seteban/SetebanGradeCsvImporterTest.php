<?php

namespace Tests\Feature\Seteban;

use App\Enums\SetebanDisciplinaTipo;
use App\Enums\UserRole;
use App\Filament\Resources\SetebanCursoResource\Pages\EditSetebanCurso;
use App\Filament\Resources\SetebanCursoResource\RelationManagers\DisciplinasRelationManager;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanCurso;
use App\Models\SetebanDisciplina;
use App\Models\User;
use App\Services\Seteban\SetebanGradeCsvImporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SetebanGradeCsvImporterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_parses_and_imports_valid_csv_matching_modelo_grade_coordenacao_format(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $curso = SetebanCurso::factory()->create([
            'slug' => 'bacharel-livre-em-teologia',
            'duracao' => null,
            'carga_horaria_total' => null,
            'requisitos_admissao' => null,
        ]);

        // Inclui UTF-8 BOM, separador ';', linhas válidas, Projeto Final e bloco opcional campo;valor
        $csv = "\xEF\xBB\xBF"
            ."ordem;disciplina;semestre;carga_horaria;ementa\r\n"
            ."1;Língua Portuguesa Aplicada I;1;40;Leitura e produção textual aplicada à teologia.\r\n"
            ."2;Exegese Bíblica;2;60;Métodos de análise exegética.\r\n"
            ."3;Projeto Final;8;80;Trabalho de conclusão do curso.\r\n"
            ."\r\n"
            ."campo;valor\r\n"
            ."duracao_total;4 anos (8 semestres)\r\n"
            ."carga_horaria_total;3200\r\n"
            ."requisitos_admissao;Ensino médio completo e carta de recomendação.\r\n";

        $importer = app(SetebanGradeCsvImporter::class);
        $preview = $importer->parse($csv);

        $this->assertTrue($preview->valido);
        $this->assertSame([], $preview->erros);
        $this->assertCount(3, $preview->disciplinas);
        $this->assertSame(180, $preview->cargaHorariaCalculada);
        $this->assertSame(SetebanDisciplinaTipo::PROJETO_FINAL->value, $preview->disciplinas[2]['tipo']);
        $this->assertSame('4 anos (8 semestres)', $preview->metadadosCurso['duracao'] ?? null);
        $this->assertSame(3200, $preview->metadadosCurso['carga_horaria_total'] ?? null);

        $this->actingAs($editor);
        $versionBefore = SetebanConteudoVersao::currentVersion();

        $importer->import($curso, $csv, substituirExistentes: true);

        $curso->refresh();
        $this->assertCount(3, $curso->disciplinas()->get());
        $this->assertSame(180, $curso->cargaHorariaCalculada());
        $this->assertSame('4 anos (8 semestres)', $curso->duracao);
        $this->assertSame(3200, $curso->carga_horaria_total);
        $this->assertSame('Ensino médio completo e carta de recomendação.', $curso->requisitos_admissao);
        $this->assertGreaterThan($versionBefore, SetebanConteudoVersao::currentVersion());

        $this->assertDatabaseHas('seteban_conteudo_audit_logs', [
            'recurso' => 'seteban_disciplinas',
            'registro_id' => $curso->id,
            'acao' => 'imported_csv',
            'user_id' => $editor->id,
        ]);
    }

    public function test_invalid_csv_reports_exact_line_numbers_and_reasons_without_modifying_database(): void
    {
        $curso = SetebanCurso::factory()->create();
        SetebanDisciplina::factory()->create([
            'curso_id' => $curso->id,
            'ordem' => 1,
            'nome' => 'Disciplina Original Preservada',
        ]);

        $invalidCsv = implode("\n", [
            'ordem;disciplina;semestre;carga_horaria;ementa',
            '1;Hermenêutica I;1;60;Ementa válida',
            'abc;Nome com ordem inválida;1;60;',
            '2;;1;60;Faltou nome da disciplina',
            '3;Teologia Sistemática;20;60;Semestre fora do limite',
            '4;Apologética;2;-10;Carga horária negativa',
            '1;Ordem duplicada;2;40;Duplicata da ordem 1',
        ]);

        $importer = app(SetebanGradeCsvImporter::class);
        $preview = $importer->parse($invalidCsv);

        $this->assertFalse($preview->valido);
        $this->assertCount(5, $preview->erros);

        $errorsByLine = collect($preview->erros)->keyBy('linha');
        $this->assertTrue($errorsByLine->has(3));
        $this->assertStringContainsString('ordem', mb_strtolower($errorsByLine->get(3)['motivo']));
        $this->assertTrue($errorsByLine->has(4));
        $this->assertStringContainsString('nome', mb_strtolower($errorsByLine->get(4)['motivo']));
        $this->assertTrue($errorsByLine->has(5));
        $this->assertStringContainsString('semestre', mb_strtolower($errorsByLine->get(5)['motivo']));
        $this->assertTrue($errorsByLine->has(6));
        $this->assertStringContainsString('carga_horaria', mb_strtolower($errorsByLine->get(6)['motivo']));
        $this->assertTrue($errorsByLine->has(7));
        $this->assertStringContainsString('duplicad', mb_strtolower($errorsByLine->get(7)['motivo']));

        // Tentar importar CSV inválido lança ValidationException e NÃO altera o banco
        try {
            $importer->import($curso, $invalidCsv, substituirExistentes: true);
            $this->fail('Esperava ValidationException para CSV inválido.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('csv', $e->errors());
        }

        $this->assertDatabaseCount('seteban_disciplinas', 1);
        $this->assertDatabaseHas('seteban_disciplinas', [
            'curso_id' => $curso->id,
            'nome' => 'Disciplina Original Preservada',
        ]);

        // Cabeçalho inválido aponta linha 1
        $badHeader = "coluna_x;coluna_y\n1;Teste";
        $badHeaderPreview = $importer->parse($badHeader);
        $this->assertFalse($badHeaderPreview->valido);
        $this->assertSame(1, $badHeaderPreview->erros[0]['linha']);
    }

    public function test_filament_csv_import_action_previews_and_imports_valid_csv_and_blocks_invalid_csv(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::SETEBAN_SITE_EDITOR,
            'is_active' => true,
        ]);

        $curso = SetebanCurso::factory()->create();

        $this->actingAs($editor);

        $validContent = "ordem;disciplina;semestre;carga_horaria;ementa\n1;Homilética I;3;40;Pregação expositiva\n2;Ética Cristã;3;40;Fundamentos éticos\n";
        $validFile = UploadedFile::fake()->createWithContent('grade.csv', $validContent);

        Livewire::test(DisciplinasRelationManager::class, [
            'ownerRecord' => $curso,
            'pageClass' => EditSetebanCurso::class,
        ])
            ->callTableAction('importarCsv', data: [
                'arquivo_csv' => $validFile,
                'substituir_existentes' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertCount(2, $curso->disciplinas()->get());
        $this->assertSame(80, $curso->cargaHorariaCalculada());

        // CSV inválido no Filament é recusado e não sobrescreve as 2 disciplinas existentes
        $invalidFile = UploadedFile::fake()->createWithContent(
            'invalido.csv',
            "ordem;disciplina;semestre;carga_horaria;ementa\n1;;1;40;Sem nome\n"
        );

        Livewire::test(DisciplinasRelationManager::class, [
            'ownerRecord' => $curso,
            'pageClass' => EditSetebanCurso::class,
        ])
            ->callTableAction('importarCsv', data: [
                'arquivo_csv' => $invalidFile,
                'substituir_existentes' => true,
            ])
            ->assertHasTableActionErrors(['arquivo_csv']);

        $this->assertCount(2, $curso->disciplinas()->get());
        $this->assertSame(
            1,
            SetebanConteudoAuditLog::query()
                ->where('recurso', 'seteban_disciplinas')
                ->where('acao', 'imported_csv')
                ->count(),
        );
    }
}
