<?php

return [

    /*
    |--------------------------------------------------------------------------
    | PQRS embebido en Silogtran
    |--------------------------------------------------------------------------
    |
    | Silogtran envía el NIT del cliente por POST, dentro de un iframe, a:
    |
    |   https://intranet.plexa.co/silogtran/pqrs/portal
    |   https://intranet.plexa.co/cotizaciones/portal
    |
    | El código para ellos se genera con: php artisan pqrs:url-embed
    | Con el NIT se muestran las solicitudes de ese cliente. Sin NIT (/embed),
    | solo el formulario.
    |
    | embed_firma: false (por defecto) = basta con el NIT.
    |   true = el POST debe traer además "firma" = hash_hmac('sha256', nit, clave)
    |   y, si trae "exp" (vencimiento), la firma es sobre "nit|exp".
    |
    | embed_secret: clave de la firma. Vacía = se deriva del APP_KEY.
    |
    | embed_origins: dominios que pueden mostrar la página en un iframe.
    |   "*" (por defecto) = cualquier página puede mostrarla, como un widget público.
    |   Para restringir, lista los dominios separados por espacio; cualquier otro
    |   sitio queda bloqueado.
    |
    */

    'embed_firma' => filter_var(env('SILOGTRAN_EMBED_FIRMA', false), FILTER_VALIDATE_BOOLEAN),

    'embed_secret' => env('SILOGTRAN_EMBED_SECRET', ''),

    'embed_origins' => env('SILOGTRAN_EMBED_ORIGINS', '*'),

];
