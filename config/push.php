<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Push notifications
    |--------------------------------------------------------------------------
    |
    | driver: log (local/CI) | fcm (Firebase HTTP v1; iOS via APNs no Firebase)
    | Sem Notification Hubs Standard (#183).
    |
    */

    'enabled' => (bool) env('PUSH_ENABLED', false),

    'driver' => env('PUSH_DRIVER', 'log'),

    'deep_link_base' => env('PUSH_DEEP_LINK_BASE', 'cbngo://eventos'),

    'fcm' => [
        /*
         * Caminho absoluto para o JSON da service account, OU JSON inline,
         * OU base64 do JSON (útil em Azure App Settings).
         */
        'credentials' => env('FCM_CREDENTIALS'),
        'project_id' => env('FCM_PROJECT_ID'),
    ],

];
