<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        /*
        | Mídia compartilhada com o portal público. Em produção, MEDIA_ROOT aponta
        | para a pasta servida pelo subdomínio de mídia e MEDIA_URL para esse
        | subdomínio. Os padrões mantêm o mesmo comportamento do disco "public".
        */
        'media' => [
            'driver' => 'local',
            'root' => env('MEDIA_ROOT') ?: storage_path('app/public'),
            'url' => env('MEDIA_URL') ?: env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        /*
        | Disco dedicado às imagens gerenciadas no módulo "SETEBAN — Site".
        | Por padrão grava em storage/app/public/seteban (servido em
        | {APP_URL}/storage/seteban/...) e pode apontar para SETEBAN_MEDIA_ROOT
        | e SETEBAN_MEDIA_URL em produção sem alterar código.
        */
        'seteban' => [
            'driver' => 'local',
            'root' => env('SETEBAN_MEDIA_ROOT') ?: storage_path('app/public/seteban'),
            'url' => rtrim((string) (env('SETEBAN_MEDIA_URL') ?: env('APP_URL').'/storage/seteban'), '/'),
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
