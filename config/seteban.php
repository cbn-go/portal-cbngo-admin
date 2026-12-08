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
];
