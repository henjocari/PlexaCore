<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Entrada de los clientes a los formularios embebidos (PQRS y cotizaciones).
 *
 * 1. Silogtran envía el NIT por POST a /silogtran/pqrs/portal o /cotizaciones/portal.
 * 2. PlexaCore lo valida y redirige al formulario con un pase cifrado ("t").
 *
 * El NIT nunca viaja en la URL y el pase no se puede modificar para ver otro cliente.
 */
class AccesoEmbed
{
    private const HORAS_PASE = 12;

    /** NIT recibido por POST. Corta la petición si no es válido. */
    public static function nitDesdePost(Request $request): string
    {
        $nit = preg_replace('/[^0-9\-]/', '', (string) $request->post('nit'));

        if (!preg_match('/^[0-9]{5,15}(-[0-9])?$/', $nit)) {
            abort(400, 'NIT de cliente no válido.');
        }

        // Opcional: solo se exige con SILOGTRAN_EMBED_FIRMA=true
        if (config('silogtran.embed_firma')) {
            $exp = (string) $request->post('exp');

            if (!hash_equals(FirmaEmbed::firmar($nit, $exp), (string) $request->post('firma'))) {
                Log::warning("Portal de clientes: firma inválida para NIT {$nit} desde {$request->ip()}");
                abort(403, 'Acceso no autorizado.');
            }
            if ($exp !== '' && (!ctype_digit($exp) || (int) $exp < time())) {
                abort(403, 'El acceso venció. Vuelve a ingresar desde Silogtran.');
            }
        }

        return $nit;
    }

    /** Pase cifrado que reemplaza al NIT en la navegación del formulario. */
    public static function pase(string $nit): string
    {
        return Crypt::encryptString(json_encode([
            'uso' => 'portal-clientes',
            'nit' => $nit,
            'exp' => now()->addHours(self::HORAS_PASE)->getTimestamp(),
        ]));
    }

    /** NIT del pase, o null si se abrió el formulario general (sin cliente). */
    public static function nitDesdePase(Request $request): ?string
    {
        if ($request->query->has('nit')) {
            abort(403, 'El NIT debe enviarse por POST.');
        }
        if (!$request->query->has('t')) {
            return null;
        }

        try {
            $datos = json_decode(Crypt::decryptString((string) $request->query('t')), true);
        } catch (\Throwable $e) {
            abort(403, 'Acceso no autorizado.');
        }

        if (!is_array($datos) || ($datos['uso'] ?? '') !== 'portal-clientes') {
            abort(403, 'Acceso no autorizado.');
        }
        if (($datos['exp'] ?? 0) < time()) {
            abort(403, 'El acceso venció. Vuelve a ingresar desde Silogtran.');
        }

        return (string) $datos['nit'];
    }
}
