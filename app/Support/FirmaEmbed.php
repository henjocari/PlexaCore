<?php

namespace App\Support;

/**
 * Clave con la que se firman los enlaces embebidos (PQRS y cotizaciones).
 * Si no se define SILOGTRAN_EMBED_SECRET en el .env, se deriva del APP_KEY,
 * así los enlaces quedan protegidos sin configurar nada.
 */
class FirmaEmbed
{
    public static function clave(): string
    {
        $propia = (string) config('silogtran.embed_secret');
        if ($propia !== '') {
            return $propia;
        }

        return hash_hmac('sha256', 'silogtran-embed', (string) config('app.key'));
    }

    public static function firmar(string $nit, ?string $exp = null): string
    {
        $base = ($exp !== null && $exp !== '') ? "{$nit}|{$exp}" : $nit;

        return hash_hmac('sha256', $base, self::clave());
    }
}
