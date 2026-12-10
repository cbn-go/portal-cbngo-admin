<?php

namespace App\Services\Seteban;

use App\Models\SetebanPost;
use Carbon\CarbonInterface;

/**
 * Gera e valida links assinados com prazo de expiração para pré-visualizar
 * postagens (rascunho ou agendadas) no site público do SETEBAN-GO antes da publicação.
 */
class SetebanPostPreviewSigner
{
    public function generateUrl(SetebanPost $post, ?CarbonInterface $expiresAt = null): string
    {
        $ttlMinutes = max(1, (int) config('seteban.preview.ttl_minutes', 120));
        $expires = ($expiresAt ?? now()->addMinutes($ttlMinutes))->getTimestamp();
        $signature = $this->sign($post->id, $post->slug, $expires);

        $siteUrl = rtrim((string) config('seteban.site_url', 'https://seteban.cbngo.org.br'), '/');
        $query = http_build_query([
            'preview_id' => $post->id,
            'expires' => $expires,
            'signature' => $signature,
        ]);

        return "{$siteUrl}/blog/{$post->slug}?{$query}";
    }

    public function sign(int $postId, string $slug, int $expires): string
    {
        $secret = $this->secret();

        return hash_hmac('sha256', "{$postId}|{$slug}|{$expires}", $secret);
    }

    public function isValid(
        SetebanPost $post,
        int $expires,
        string $signature,
        ?CarbonInterface $now = null,
    ): bool {
        $secret = $this->secret();

        if ($secret === '' || $signature === '') {
            return false;
        }

        $reference = ($now ?? now())->getTimestamp();
        if ($expires < $reference) {
            return false;
        }

        $expected = $this->sign($post->id, $post->slug, $expires);

        return hash_equals($expected, $signature);
    }

    private function secret(): string
    {
        $configured = (string) config('seteban.preview.secret', '');

        if ($configured !== '') {
            return $configured;
        }

        return (string) config('app.key', '');
    }
}
