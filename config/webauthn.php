<?php

$allowedOrigins = array_values(array_filter(array_map(
    static fn (string $origin): string => rtrim(trim($origin), '/'),
    explode(',', (string) env('WEBAUTHN_ALLOWED_ORIGINS', '')),
)));

return [

    /*
    |--------------------------------------------------------------------------
    | Relying Party (RP)
    |--------------------------------------------------------------------------
    |
    | Quando nulos, herdam automaticamente o host de APP_URL e APP_NAME
    | (mantendo 100% de compatibilidade com os painéis Filament). Em produção
    | com App Web e Mobile desacoplados, defina WEBAUTHN_RP_ID=cbngo.org.br.
    |
    */
    'rp_id' => env('WEBAUTHN_RP_ID') ?: null,

    'rp_name' => env('WEBAUTHN_RP_NAME') ?: null,

    /*
    |--------------------------------------------------------------------------
    | Origens WebAuthn permitidas além de APP_URL
    |--------------------------------------------------------------------------
    |
    | Lista separada por vírgula de origens extras autorizadas, por exemplo:
    | http://localhost:5173,https://app.cbngo.org.br,android:apk-key-hash:...
    |
    */
    'allowed_origins' => $allowedOrigins,

];
