<?php

namespace Tests\Unit\Models;

use App\Models\SetebanInscricao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SetebanInscricaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_configuration_matches_table_contract(): void
    {
        $model = new SetebanInscricao;

        $this->assertSame('seteban_inscricoes', $model->getTable());
        $this->assertNull(SetebanInscricao::UPDATED_AT);
        $this->assertSame('site-seteban', SetebanInscricao::ORIGEM_SITE);
    }

    public function test_factory_creates_valid_enrollment_with_casts_and_synchronized_whatsapp(): void
    {
        $inscricao = SetebanInscricao::factory()->create();

        $this->assertDatabaseHas('seteban_inscricoes', [
            'id' => $inscricao->id,
            'email' => $inscricao->email,
            'origem' => 'site-seteban',
        ]);

        $this->assertInstanceOf(Carbon::class, $inscricao->lgpd_consentimento_em);
        $this->assertInstanceOf(Carbon::class, $inscricao->created_at);
        $this->assertSame('bacharel-livre-em-teologia', $inscricao->curso);
        $this->assertContains($inscricao->unidade, ['sede', 'renovo', 'filadelfia', 'anapolis', 'rio-verde']);
        $this->assertContains($inscricao->modalidade, ['Presencial', 'Semipresencial']);

        $extractedDigits = preg_replace('/\D+/', '', $inscricao->whatsapp);
        $this->assertSame($extractedDigits, $inscricao->whatsapp_digits);
        $this->assertMatchesRegularExpression('/^\d{10,11}$/', $inscricao->whatsapp_digits);
    }

    public function test_factory_states_unidade_and_sem_campos_opcionais(): void
    {
        $inscricao = SetebanInscricao::factory()
            ->unidade('rio-verde')
            ->semCamposOpcionais()
            ->create();

        $this->assertSame('rio-verde', $inscricao->unidade);
        $this->assertNull($inscricao->cidade_uf);
        $this->assertNull($inscricao->igreja);
        $this->assertNull($inscricao->pastor);
        $this->assertNull($inscricao->modalidade);
        $this->assertNull($inscricao->observacoes);
    }
}
