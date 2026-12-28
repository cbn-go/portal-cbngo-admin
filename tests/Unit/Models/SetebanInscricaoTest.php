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

    public function test_config_maps_and_label_helpers_with_fallback(): void
    {
        $unidades = SetebanInscricao::unidadeOptions();
        $cursos = SetebanInscricao::cursoOptions();

        $this->assertSame([
            'sede' => 'Sede — Goiânia',
            'renovo' => 'Extensão Renovo — Goiânia',
            'filadelfia' => 'Extensão Filadélfia — Goiânia',
            'anapolis' => 'Extensão Anápolis',
            'rio-verde' => 'Extensão Rio Verde',
        ], $unidades);

        $this->assertSame([
            'bacharel-livre-em-teologia' => 'Bacharel Livre em Teologia',
            'teologia-basica' => 'Teologia Básica',
        ], $cursos);

        $this->assertSame('EAD', SetebanInscricao::unidadeLabel(''));
        $this->assertSame('Sede — Goiânia', SetebanInscricao::unidadeLabel('sede'));
        $this->assertSame('nova-extensao', SetebanInscricao::unidadeLabel('nova-extensao'));
        $this->assertSame('Bacharel Livre em Teologia', SetebanInscricao::cursoLabel('bacharel-livre-em-teologia'));
        $this->assertSame('outro-curso', SetebanInscricao::cursoLabel('outro-curso'));
    }

    public function test_normalize_whatsapp_search_digits_handles_masks_ddi_and_non_digits(): void
    {
        $this->assertSame('62981631570', SetebanInscricao::normalizeWhatsappSearchDigits('(62) 98163-1570'));
        $this->assertSame('62981631570', SetebanInscricao::normalizeWhatsappSearchDigits('+55 (62) 98163-1570'));
        $this->assertSame('62981631570', SetebanInscricao::normalizeWhatsappSearchDigits('5562981631570'));
        $this->assertSame('62981631570', SetebanInscricao::normalizeWhatsappSearchDigits('62981631570'));
        $this->assertSame('981631570', SetebanInscricao::normalizeWhatsappSearchDigits('98163-1570'));
        $this->assertSame('', SetebanInscricao::normalizeWhatsappSearchDigits('Maria Clara'));
    }

    public function test_whatsapp_url_includes_ddi_55_without_duplicating_and_initial_message(): void
    {
        $inscricao = SetebanInscricao::factory()->make([
            'nome' => 'Maria Clara',
            'whatsapp' => '(62) 98163-1570',
            'whatsapp_digits' => '62981631570',
            'curso' => 'bacharel-livre-em-teologia',
            'unidade' => 'sede',
        ]);

        $url = $inscricao->whatsappUrl();

        $this->assertNotNull($url);
        $this->assertStringStartsWith('https://wa.me/5562981631570?text=', $url);
        $this->assertStringContainsString(rawurlencode('Maria Clara'), $url);
        $this->assertStringContainsString(rawurlencode('Bacharel Livre em Teologia'), $url);
        $this->assertStringContainsString(rawurlencode('Sede — Goiânia'), $url);

        // Não duplica DDI 55 quando whatsapp_digits já começa com 55 (12 ou 13 dígitos)
        $comDdi = SetebanInscricao::factory()->make([
            'whatsapp_digits' => '5562981631570',
        ]);
        $this->assertStringStartsWith('https://wa.me/5562981631570?text=', (string) $comDdi->whatsappUrl());

        // Sem dígitos retorna null
        $semTelefone = SetebanInscricao::factory()->make([
            'whatsapp' => '',
            'whatsapp_digits' => '',
        ]);
        $this->assertNull($semTelefone->whatsappUrl());
    }

    public function test_mailto_url_sanitizes_email_and_includes_subject(): void
    {
        $inscricao = SetebanInscricao::factory()->make([
            'email' => "maria@example.com\r\nBcc:evil@example.com",
            'curso' => 'bacharel-livre-em-teologia',
        ]);

        $url = $inscricao->mailtoUrl();

        $this->assertNotNull($url);
        $this->assertStringStartsWith('mailto:maria@example.comBcc:evil@example.com?subject=', $url);
        $this->assertStringNotContainsString("\r", $url);
        $this->assertStringNotContainsString("\n", $url);
        $this->assertStringContainsString(rawurlencode('Bacharel Livre em Teologia'), $url);

        $semEmail = SetebanInscricao::factory()->make(['email' => '   ']);
        $this->assertNull($semEmail->mailtoUrl());
    }
}
