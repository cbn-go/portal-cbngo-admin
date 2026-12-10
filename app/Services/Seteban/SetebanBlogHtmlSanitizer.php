<?php

namespace App\Services\Seteban;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanitizador HTML dedicado ao Blog do SETEBAN-GO:
 * - permite tags editoriais seguras (títulos, listas, links, citações, imagens);
 * - remove <script>, <style>, atributos on* e protocolos perigosos;
 * - permite <iframe> EXCLUSIVAMENTE para embeds HTTPS oficiais do YouTube.
 */
class SetebanBlogHtmlSanitizer
{
    private const YOUTUBE_EMBED_REGEX = '/^https:\/\/(?:www\.youtube\.com|youtube\.com|www\.youtube-nocookie\.com)\/embed\/[A-Za-z0-9_-]{11}(?:\?[^"\'\s<>]*)?$/i';

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowElement('img', ['src', 'alt', 'title', 'class', 'width', 'height', 'loading'])
            ->allowElement('blockquote', ['cite'])
            ->allowElement('figure', ['class'])
            ->allowElement('figcaption', ['class'])
            ->allowElement('a', ['href', 'title', 'target', 'rel', 'class'])
            ->allowElement('u')
            ->allowElement('s')
            ->allowElement('del')
            ->allowElement('h2', ['class'])
            ->allowElement('h3', ['class'])
            ->allowElement('h4', ['class'])
            ->allowElement('p', ['class'])
            ->allowElement('div', ['class'])
            ->allowElement('span', ['class'])
            ->allowElement('hr')
            ->allowElement('br')
            ->dropElement('script')
            ->dropElement('style')
            ->dropElement('iframe')
            ->dropElement('object')
            ->dropElement('embed')
            ->dropElement('form')
            ->allowRelativeMedias()
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->allowMediaSchemes(['http', 'https'])
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel']);

        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $preservedIframes = [];

        // Extrai apenas iframes válidos do YouTube antes da sanitização principal;
        // qualquer outro iframe é descartado por completo.
        $prepared = preg_replace_callback(
            '/<iframe\b([^>]*)>.*?<\/iframe>/is',
            function (array $matches) use (&$preservedIframes): string {
                $safeIframe = $this->sanitizeYoutubeIframe($matches[1]);

                if ($safeIframe === null) {
                    return '';
                }

                $token = 'SETEBAN_YT_IFRAME_'.count($preservedIframes).'_TOKEN';
                $preservedIframes[$token] = $safeIframe;

                return "<p>{$token}</p>";
            },
            $html,
        ) ?? $html;

        // Remove protocolos perigosos residuais em atributos href/src
        $prepared = preg_replace('/(?:href|src)=[\'"]\s*(?:javascript|vbscript|data):[^\'"]*[\'"]/i', '', $prepared) ?? $prepared;

        $clean = $this->sanitizer->sanitize($prepared);

        foreach ($preservedIframes as $token => $safeIframe) {
            $clean = str_replace("<p>{$token}</p>", $safeIframe, $clean);
            $clean = str_replace($token, $safeIframe, $clean);
        }

        return trim($clean);
    }

    private function sanitizeYoutubeIframe(string $rawAttributes): ?string
    {
        if (preg_match('/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $rawAttributes, $srcMatch) !== 1) {
            return null;
        }

        $src = trim($srcMatch[1] !== '' ? $srcMatch[1] : $srcMatch[2]);

        if (preg_match(self::YOUTUBE_EMBED_REGEX, $src) !== 1) {
            return null;
        }

        $attrs = [
            'src' => $src,
            'loading' => 'lazy',
            'referrerpolicy' => 'strict-origin-when-cross-origin',
            'allow' => 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture',
        ];

        if (preg_match('/\btitle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $rawAttributes, $titleMatch) === 1) {
            $title = trim($titleMatch[1] !== '' ? $titleMatch[1] : ($titleMatch[2] ?? ''));
            if ($title !== '') {
                $attrs['title'] = $title;
            }
        }

        foreach (['width', 'height'] as $dim) {
            if (preg_match('/\b'.$dim.'\s*=\s*(?:"(\d{2,4})"|\'(\d{2,4})\')/i', $rawAttributes, $dimMatch) === 1) {
                $val = $dimMatch[1] !== '' ? $dimMatch[1] : $dimMatch[2];
                $attrs[$dim] = $val;
            }
        }

        $compiled = [];
        foreach ($attrs as $key => $value) {
            $compiled[] = $key.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
        }

        return '<iframe '.implode(' ', $compiled).' allowfullscreen></iframe>';
    }
}
