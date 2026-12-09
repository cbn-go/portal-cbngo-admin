<?php

namespace Tests\Feature\Seteban;

use App\Models\SetebanCurso;
use App\Models\SetebanUnidade;
use App\Models\SetebanValor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SetebanValoresDisplayRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_validity_window_excludes_future_and_expired_and_includes_boundary_dates(): void
    {
        $hoje = Carbon::parse('2026-12-10');
        $curso = SetebanCurso::factory()->create(['exibir_valores_site' => true]);

        // 1. Vencido (fim = ontem) -> NÃO aparece
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => null,
            'descricao' => 'Mensalidade Antiga',
            'valor_centavos' => 12000,
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => '2026-12-09',
            'ordem' => 1,
        ]);

        // 2. Futuro (início = amanhã) -> NÃO aparece
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => null,
            'descricao' => 'Mensalidade 2027',
            'valor_centavos' => 25000,
            'vigencia_inicio' => '2026-12-11',
            'vigencia_fim' => null,
            'ordem' => 2,
        ]);

        // 3. Início hoje, sem fim -> VIGENTE
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => null,
            'descricao' => 'Matrícula',
            'valor_centavos' => 10000,
            'vigencia_inicio' => '2026-12-10',
            'vigencia_fim' => null,
            'ordem' => 3,
        ]);

        // 4. Fim hoje -> VIGENTE
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => null,
            'descricao' => 'Material didático',
            'valor_centavos' => 8000,
            'vigencia_inicio' => '2026-06-01',
            'vigencia_fim' => '2026-12-10',
            'ordem' => 4,
        ]);

        $vigentes = $curso->valoresVigentesParaSite(null, $hoje);

        $this->assertSame(
            ['Matrícula', 'Material didático'],
            $vigentes->pluck('descricao')->all(),
        );
    }

    public function test_unit_specific_value_overrides_general_value_with_same_description_only_when_valid(): void
    {
        $hoje = Carbon::parse('2026-12-10');
        $curso = SetebanCurso::factory()->create(['exibir_valores_site' => true]);
        $sede = SetebanUnidade::factory()->create(['slug' => 'sede']);
        $anapolis = SetebanUnidade::factory()->create(['slug' => 'anapolis']);

        // Gerais vigentes
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => null,
            'descricao' => 'Matrícula',
            'valor_centavos' => 10000,
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => null,
            'ordem' => 1,
        ]);
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => null,
            'descricao' => 'Mensalidade',
            'valor_centavos' => 20000,
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => null,
            'ordem' => 2,
        ]);
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => null,
            'descricao' => 'Taxa de formatura',
            'valor_centavos' => 30000,
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => null,
            'ordem' => 3,
        ]);

        // Override vigente em Anápolis para "mensalidade" (case-insensitive)
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => $anapolis->id,
            'descricao' => 'mensalidade',
            'valor_centavos' => 15000,
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => null,
            'ordem' => 2,
        ]);

        // Override VENCIDO em Anápolis para "Taxa de formatura" -> deve ser ignorado, mantendo o geral
        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => $anapolis->id,
            'descricao' => 'Taxa de formatura',
            'valor_centavos' => 1000,
            'vigencia_inicio' => '2025-01-01',
            'vigencia_fim' => '2025-12-31',
            'ordem' => 3,
        ]);

        // Para Anápolis: Matrícula geral (10000), Mensalidade específica (15000), Taxa geral (30000)
        $paraAnapolis = $curso->valoresVigentesParaSite($anapolis->id, $hoje);
        $this->assertCount(3, $paraAnapolis);
        $this->assertSame(10000, $paraAnapolis[0]->valor_centavos);
        $this->assertNull($paraAnapolis[0]->unidade_id);
        $this->assertSame(15000, $paraAnapolis[1]->valor_centavos);
        $this->assertSame($anapolis->id, $paraAnapolis[1]->unidade_id);
        $this->assertSame(30000, $paraAnapolis[2]->valor_centavos);
        $this->assertNull($paraAnapolis[2]->unidade_id);

        // Para Sede (sem override): todos gerais (10000, 20000, 30000)
        $paraSede = $curso->valoresVigentesParaSite($sede->id, $hoje);
        $this->assertSame([10000, 20000, 30000], $paraSede->pluck('valor_centavos')->all());
    }

    public function test_course_toggle_hides_values_and_returns_consulte_a_secretaria_when_disabled(): void
    {
        $curso = SetebanCurso::factory()->create(['exibir_valores_site' => false]);

        SetebanValor::factory()->create([
            'curso_id' => $curso->id,
            'unidade_id' => null,
            'descricao' => 'Mensalidade',
            'valor_centavos' => 18000,
            'vigencia_inicio' => now()->subDay()->toDateString(),
            'vigencia_fim' => null,
        ]);

        $this->assertCount(0, $curso->valoresVigentesParaSite());
        $this->assertSame(SetebanValor::MENSAGEM_CONSULTE_SECRETARIA, $curso->resumoValoresParaSite());

        $curso->update(['exibir_valores_site' => true]);
        $curso->refresh();

        $this->assertCount(1, $curso->valoresVigentesParaSite());
        $this->assertStringContainsString('R$ 180,00', $curso->resumoValoresParaSite());
    }

    public function test_model_rejects_negative_value_invalid_installments_and_end_before_start(): void
    {
        $curso = SetebanCurso::factory()->create();

        try {
            SetebanValor::query()->create([
                'curso_id' => $curso->id,
                'descricao' => 'Mensalidade',
                'valor_centavos' => -100,
                'vigencia_inicio' => '2026-01-01',
            ]);
            $this->fail('Esperava ValidationException para valor_centavos negativo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('valor_centavos', $e->errors());
        }

        try {
            SetebanValor::query()->create([
                'curso_id' => $curso->id,
                'descricao' => 'Mensalidade',
                'valor_centavos' => 10000,
                'parcelas' => 0,
                'vigencia_inicio' => '2026-01-01',
            ]);
            $this->fail('Esperava ValidationException para parcelas < 1.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parcelas', $e->errors());
        }

        try {
            SetebanValor::query()->create([
                'curso_id' => $curso->id,
                'descricao' => 'Mensalidade',
                'valor_centavos' => 10000,
                'vigencia_inicio' => '2026-06-01',
                'vigencia_fim' => '2026-05-01',
            ]);
            $this->fail('Esperava ValidationException para vigencia_fim antes de vigencia_inicio.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('vigencia_fim', $e->errors());
        }

        $this->assertDatabaseCount('seteban_valores', 0);
    }
}
