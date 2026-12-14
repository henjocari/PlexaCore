<?php

return [

    /*
    |--------------------------------------------------------------------------
    | PQRS embebido en Silogtran
    |--------------------------------------------------------------------------
    |
    | Silogtran muestra el Centro PQRS dentro de un iframe con el NIT del
    | cliente en la URL:
    |
    |   https://intranet.plexa.co/silogtran/pqrs/embed?nit=900123456
    |   https://intranet.plexa.co/cotizaciones/embed?nit=900123456
    |
    | Con el NIT se muestran las solicitudes de ese cliente. Sin NIT, solo el
    | formulario.
    |
    | embed_firma: false (por defecto) = basta con el NIT. Ojo: quien cambie el
    |   NIT en la URL ve las solicitudes de ese otro cliente.
    |   true = la URL debe traer además "firma" = hash_hmac('sha256', nit, clave)
    |   y, si trae "exp" (vencimiento), la firma es sobre "nit|exp".
    |
    | embed_secret: clave de la firma. Vacía = se deriva del APP_KEY.
    |
    | embed_origins: dominios que pueden mostrar la página en un iframe
    |   (separados por espacio). Cualquier otro sitio queda bloqueado.
    |
    */

    'embed_firma' => filter_var(env('SILOGTRAN_EMBED_FIRMA', false), FILTER_VALIDATE_BOOLEAN),

    'embed_secret' => env('SILOGTRAN_EMBED_SECRET', ''),

    'embed_origins' => env('SILOGTRAN_EMBED_ORIGINS', 'https://plexa.colombiasoftware.net'),

];
