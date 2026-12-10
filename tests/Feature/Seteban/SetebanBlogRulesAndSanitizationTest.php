<?php

namespace Tests\Feature\Seteban;

use App\Enums\SetebanPostStatus;
use App\Models\SetebanPost;
use App\Services\Seteban\SetebanBlogHtmlSanitizer;
use App\Services\Seteban\SetebanPostPreviewSigner;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SetebanBlogRulesAndSanitizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_scheduled_published_lifecycle_and_draft_never_visible_to_public(): void
    {
        $agora = Carbon::parse('2026-12-10 10:00:00');

        // 1. Rascunho (mesmo com publicado_em no passado!) NUNCA aparece no site
        $rascunho = SetebanPost::factory()->create([
            'titulo' => 'Formatura 2026',
            'slug' => 'formatura-2026',
            'status' => SetebanPostStatus::RASCUNHO,
            'publicado_em' => $agora->copy()->subHour(),
        ]);

        $this->assertFalse($rascunho->isVisivelNoSite($agora));
        $this->assertFalse($rascunho->foiPublicada());
        $this->assertCount(0, SetebanPost::query()->visiveisNoSite($agora)->get());

        $resolucaoDireta = SetebanPost::resolverParaSite('formatura-2026', $agora);
        $this->assertNull($resolucaoDireta['post']);
        $this->assertNull($resolucaoDireta['redirect_to']);

        // 2. Transição para Agendado (futuro: +2 horas) -> ainda invisível agora, visível quando chega a data!
        $dataAgendada = $agora->copy()->addHours(2);
        $rascunho->update([
            'status' => SetebanPostStatus::AGENDADO,
            'publicado_em' => $dataAgendada,
        ]);
        $rascunho->refresh();

        $this->assertFalse($rascunho->isVisivelNoSite($agora));
        $this->assertNull(SetebanPost::resolverParaSite('formatura-2026', $agora)['post']);

        // Quando o relógio atinge a data agendada, aparece sozinho sem intervenção manual
        $this->assertTrue($rascunho->isVisivelNoSite($dataAgendada));
        $this->assertCount(1, SetebanPost::query()->visiveisNoSite($dataAgendada)->get());
        $this->assertSame($rascunho->id, SetebanPost::resolverParaSite('formatura-2026', $dataAgendada)['post']?->id);

        // 3. Transição para Publicado -> visível imediatamente e marca primeira_publicacao_em
        $rascunho->update([
            'status' => SetebanPostStatus::PUBLICADO,
            'publicado_em' => $agora,
        ]);
        $rascunho->refresh();

        $this->assertTrue($rascunho->isVisivelNoSite($agora));
        $this->assertTrue($rascunho->foiPublicada());
        $this->assertNotNull($rascunho->primeira_publicacao_em);
        $aposPublicacao = SetebanPost::resolverParaSite('formatura-2026', $agora);
        $this->assertNotNull($aposPublicacao['post']);
        $this->assertSame($rascunho->id, $aposPublicacao['post']->id);
    }

    public function test_html_sanitizer_strips_scripts_event_handlers_and_non_youtube_iframes_while_keeping_youtube(): void
    {
        $dirtyHtml = <<<'HTML'
<h2>Título da Matéria</h2>
<p onclick="alert('xss')">Texto com <strong>negrito</strong> e <a href="https://seteban.cbngo.org.br" onmouseover="steal()">link seguro</a>.</p>
<p><a href="javascript:alert(1)">Link malicioso</a></p>
<script>window.location='https://evil.test'</script>
<img src="https://painel.cbngo.org.br/storage/seteban/blog/foto.webp" alt="Aula" onerror="alert(2)">
<blockquote><p>Citação bíblica</p></blockquote>
<iframe src="https://evil.example/embed/123" width="560" height="315"></iframe>
<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" title="Vídeo institucional" width="560" height="315" allowfullscreen onload="evil()"></iframe>
<iframe src="https://www.youtube-nocookie.com/embed/abcDEF12345?rel=0" width="560" height="315"></iframe>
HTML;

        $sanitizer = app(SetebanBlogHtmlSanitizer::class);
        $clean = $sanitizer->sanitize($dirtyHtml);

        $this->assertStringContainsString('<h2>Título da Matéria</h2>', $clean);
        $this->assertStringContainsString('<strong>negrito</strong>', $clean);
        $this->assertStringContainsString('<blockquote>', $clean);
        $this->assertStringContainsString('https://www.youtube.com/embed/dQw4w9WgXcQ', $clean);
        $this->assertStringContainsString('https://www.youtube-nocookie.com/embed/abcDEF12345?rel=0', $clean);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onmouseover', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('onload', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('evil.example', $clean);

        // Salvamento via Model aplica sanitização automaticamente
        $post = SetebanPost::factory()->create([
            'corpo' => '<p onclick="hack()">Seguro</p><script>alert(9)</script>',
        ]);

        $this->assertStringNotContainsString('<script', $post->corpo);
        $this->assertStringNotContainsString('onclick', $post->corpo);
        $this->assertStringContainsString('Seguro', $post->corpo);
    }

    public function test_slug_change_creates_redirect_only_for_published_posts_and_prevents_loops(): void
    {
        // Rascunho alterado NÃO cria redirecionamento
        $post = SetebanPost::factory()->create([
            'slug' => 'rascunho-inicial',
            'status' => SetebanPostStatus::RASCUNHO,
        ]);

        $post->update(['slug' => 'slug-antes-de-publicar']);
        $this->assertDatabaseCount('seteban_posts_redirecionamentos', 0);

        // Publica e depois altera slug -> grava redirecionamento
        $post->update(['status' => SetebanPostStatus::PUBLICADO]);
        $post->update(['slug' => 'slug-novo-publicado']);

        $this->assertDatabaseHas('seteban_posts_redirecionamentos', [
            'post_id' => $post->id,
            'slug_antigo' => 'slug-antes-de-publicar',
        ]);

        $resolved = SetebanPost::resolverParaSite('slug-antes-de-publicar');
        $this->assertNull($resolved['post']);
        $this->assertSame('slug-novo-publicado', $resolved['redirect_to']);

        // Se voltar para o slug antigo, remove entrada que causaria loop e redireciona o anterior
        $post->update(['slug' => 'slug-antes-de-publicar']);

        $this->assertDatabaseMissing('seteban_posts_redirecionamentos', [
            'slug_antigo' => 'slug-antes-de-publicar',
        ]);
        $this->assertDatabaseHas('seteban_posts_redirecionamentos', [
            'post_id' => $post->id,
            'slug_antigo' => 'slug-novo-publicado',
        ]);
    }

    public function test_signed_preview_url_validates_signature_and_expiration(): void
    {
        $post = SetebanPost::factory()->create([
            'slug' => 'rascunho-secreto',
            'status' => SetebanPostStatus::RASCUNHO,
        ]);

        $signer = app(SetebanPostPreviewSigner::class);
        $now = Carbon::parse('2026-12-10 10:00:00');
        $expiresAt = $now->copy()->addHours(2);

        $url = $signer->generateUrl($post, $expiresAt);
        $this->assertStringContainsString('/blog/rascunho-secreto', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame((string) $post->id, $query['preview_id'] ?? null);
        $this->assertSame((string) $expiresAt->getTimestamp(), $query['expires'] ?? null);
        $signature = (string) ($query['signature'] ?? '');
        $this->assertNotSame('', $signature);

        // Válido dentro do prazo
        $this->assertTrue($signer->isValid($post, (int) $query['expires'], $signature, $now->copy()->addHour()));

        // Recusado após expiração
        $this->assertFalse($signer->isValid($post, (int) $query['expires'], $signature, $expiresAt->copy()->addSecond()));

        // Recusado se assinatura adulterada
        $this->assertFalse($signer->isValid($post, (int) $query['expires'], str_repeat('a', 64), $now));
    }

    public function test_seo_summary_scheduled_date_and_unique_slug_constraints(): void
    {
        // Resumo > 160 chars recusado
        try {
            SetebanPost::factory()->create(['resumo' => str_repeat('a', 161)]);
            $this->fail('Esperava ValidationException para resumo > 160.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('resumo', $e->errors());
        }

        // SEO título > 60 chars recusado
        try {
            SetebanPost::factory()->create(['seo_titulo' => str_repeat('t', 61)]);
            $this->fail('Esperava ValidationException para seo_titulo > 60.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('seo_titulo', $e->errors());
        }

        // SEO descrição > 155 chars recusado
        try {
            SetebanPost::factory()->create(['seo_descricao' => str_repeat('d', 156)]);
            $this->fail('Esperava ValidationException para seo_descricao > 155.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('seo_descricao', $e->errors());
        }

        // Agendado sem publicado_em recusado
        try {
            SetebanPost::factory()->create([
                'status' => SetebanPostStatus::AGENDADO,
                'publicado_em' => null,
            ]);
            $this->fail('Esperava ValidationException para agendado sem data.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('publicado_em', $e->errors());
        }

        // Slug único garantido no banco
        SetebanPost::factory()->create(['slug' => 'slug-unico-blog']);

        $this->expectException(QueryException::class);
        SetebanPost::factory()->create(['slug' => 'slug-unico-blog']);
    }
}
