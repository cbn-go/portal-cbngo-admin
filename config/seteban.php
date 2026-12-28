<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Unidades do SETEBAN-GO
    |--------------------------------------------------------------------------
    | Mapa único de slugs (alinhado a site-seteban-go/content/dados/unidades.json)
    | para rótulos legíveis exibidos no painel administrativo.
    */
    'unidades' => [
        'sede' => 'Sede — Goiânia',
        'renovo' => 'Extensão Renovo — Goiânia',
        'filadelfia' => 'Extensão Filadélfia — Goiânia',
        'anapolis' => 'Extensão Anápolis',
        'rio-verde' => 'Extensão Rio Verde',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cursos do SETEBAN-GO
    |--------------------------------------------------------------------------
    | Mapa único de slugs (alinhado a site-seteban-go/content/dados/cursos.json)
    | para rótulos legíveis exibidos no painel administrativo.
    */
    'cursos' => [
        'bacharel-livre-em-teologia' => 'Bacharel Livre em Teologia',
        'teologia-basica' => 'Teologia Básica',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cuidados de LGPD e Retenção de Dados
    |--------------------------------------------------------------------------
    | Prazo de retenção acordado para pré-inscrições (exclusão/anonimização
    | automatizada prevista para versão futura).
    */
    'lgpd' => [
        'retention_months' => 12,
        'notice' => 'LGPD: dados pessoais destinados exclusivamente ao contato de matrícula no SETEBAN-GO. Todo acesso às fichas é registrado. Prazo de retenção: 12 meses.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tabelas de conteúdo expostas ao usuário MySQL `seteban_site_leitura`
    |--------------------------------------------------------------------------
    | Lista canônica de tabelas que recebem GRANT SELECT exclusivo para o site
    | público do SETEBAN-GO. Nunca incluir `seteban_inscricoes`, tabelas de
    | auditoria (`*_logs`) nem tabelas administrativas do painel.
    */
    'content_tables' => [
        'seteban_conteudo_versao',
        'seteban_midias',
        'seteban_unidades',
        'seteban_horarios',
        'seteban_cursos',
        'seteban_curso_unidade',
        'seteban_disciplinas',
        'seteban_valores',
        'seteban_contato',
        'seteban_categorias_blog',
        'seteban_posts',
        'seteban_posts_redirecionamentos',
    ],

    /*
    |--------------------------------------------------------------------------
    | URL pública do site SETEBAN-GO e pré-visualização assinada do Blog
    |--------------------------------------------------------------------------
    | Utilizados para gerar links assinados com prazo de expiração (HMAC-SHA256)
    | permitindo pré-visualizar rascunhos e agendados antes da publicação.
    */
    'site_url' => env('SETEBAN_SITE_URL', 'https://seteban.cbngo.org.br'),

    'preview' => [
        'secret' => env('SETEBAN_PREVIEW_SECRET', ''),
        'ttl_minutes' => (int) env('SETEBAN_PREVIEW_TTL_MINUTES', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Imagens do site SETEBAN-GO
    |--------------------------------------------------------------------------
    | Configurações de validação e redimensionamento do disco dedicado `seteban`.
    */
    'images' => [
        'disk' => 'seteban',
        'accepted_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/webp',
        ],
        'accepted_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'max_size_kb' => 5120,
        'min_width' => 400,
        'min_height' => 300,
        'max_dimension' => 1600,
        'webp_quality' => 85,
        'alt_text_min_length' => 5,
        'alt_text_max_length' => 255,
    ],
];
