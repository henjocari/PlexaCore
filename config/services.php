<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    
    'silogtran' => [
        'user'     => env('SILOGTRAN_USER'),
        'password' => env('SILOGTRAN_PASSWORD'),
        'tokens' => [
            'manifiestos'       => env('TOKEN_SYNC_MANIFIESTOS'),
            'bi_manifiestos'    => env('TOKEN_BI_MANIFIESTOS'),
            'remesas'           => env('TOKEN_SYNC_REMESAS'),
            'bi_remesas'        => env('TOKEN_BI_REMESAS'),
            'liquidaciones'     => env('TOKEN_SYNC_LIQUIDACIONES'),
            'bi_liquidaciones'  => env('TOKEN_BI_LIQUIDACIONES'),
            'tarifas'           => env('TOKEN_SYNC_TARIFAS'),
            'bi_tarifas'        => env('TOKEN_BI_TARIFAS'),
            'fletes'            => env('TOKEN_SYNC_FLETES'),
            'bi_fletes'         => env('TOKEN_BI_FLETES'),
            'rutas'             => env('TOKEN_SYNC_RUTAS'),
            'bi_rutas'          => env('TOKEN_BI_RUTAS'),
            'remitentes'        => env('TOKEN_SYNC_REMITENTES'),
            'bi_remitentes'     => env('TOKEN_BI_REMITENTES'),
            'doc_vehiculos'     => env('TOKEN_SYNC_DOC_VEHICULOS'),
            'bi_doc_vehiculos'  => env('TOKEN_BI_DOC_VEHICULOS'),
            'doc_trailers'      => env('TOKEN_SYNC_DOC_TRAILERS'),
            'bi_doc_trailers'   => env('TOKEN_BI_DOC_TRAILERS'),
            'doc_poseedores'    => env('TOKEN_SYNC_DOC_POSEEDORES'),
            'bi_doc_poseedores' => env('TOKEN_BI_DOC_POSEEDORES'),
            'doc_conductores'   => env('TOKEN_SYNC_DOC_CONDUCTORES'),
            'bi_doc_conductores'=> env('TOKEN_BI_DOC_CONDUCTORES'),
        ],
    ],

];
