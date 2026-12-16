<?php
 
namespace App\Support;
 
use App\Models\ClienteEmbed;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
 
/**
* Entrada de los clientes a los formularios embebidos (PQRS y cotizaciones).
*
* Flujo actual ("por debajo", sin NIT ni token en la URL):
*   1. Silogtran envía el NIT por POST a /silogtran/pqrs/portal o /cotizaciones/portal.
*   2. portal() guarda el NIT en la sesión (cookie cifrada HttpOnly) y redirige
*      a la URL limpia del formulario, sin parámetros.
*   3. embed() resuelve el NIT desde la sesión.
*
* Respaldos compatibles:
*   ?c=<token>  enlace fijo por cliente (tabla clientes_embed).
*   ?t=<pase>   pase cifrado temporal de 12 h (versión anterior).
*
* El NIT nunca aparece en la URL en ninguno de los modos.
*/
class AccesoEmbed
{
    private const HORAS_PASE = 12;
    private const HORAS_SESION = 12;
 
    /* =====================================================================
     *  ENTRADA POR POST (la usa /portal)
     * ===================================================================== */
 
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

        self::verificarOrigen($request);

        return $nit;
    }

    /**
     * Solo se acepta el POST si viene del portal de Silogtran (o de Plexa).
     * Dominios en SILOGTRAN_EMBED_ORIGINS, separados por espacio.
     */
    private static function verificarOrigen(Request $request): void
    {
        // SILOGTRAN_EMBED_ORIGINS=* → se permite desde cualquier página
        if (trim((string) config('silogtran.embed_origins')) === '*') {
            return;
        }

        $origen = (string) ($request->headers->get('Origin') ?: $request->headers->get('Referer'));
        if ($origen === '' || $origen === 'null') {
            return; // algunos navegadores no lo envían; no se bloquea por eso
        }

        $host = strtolower((string) parse_url($origen, PHP_URL_HOST));
        $permitidos = array_filter(array_map(
            fn ($u) => strtolower((string) parse_url(trim($u), PHP_URL_HOST)),
            array_merge(preg_split('/[\s,]+/', (string) config('silogtran.embed_origins')), [(string) config('app.url')])
        ));

        if (!in_array($host, $permitidos, true)) {
            Log::warning("Portal de clientes: POST desde dominio no permitido ({$host}) IP {$request->ip()}");
            abort(403, 'Acceso no autorizado.');
        }
    }
 
    /**
     * Abre el formulario del cliente con la URL limpia: el NIT queda en la sesión.
     * Dentro de un iframe (donde el navegador bloquea la cookie de sesión) se usa
     * en cambio el pase cifrado ?t=.
     */
    public static function entrar(Request $request, string $nit, string $ruta): \Illuminate\Http\RedirectResponse
    {
        if ($request->headers->get('Sec-Fetch-Dest') === 'iframe') {
            return redirect()->route($ruta, ['t' => self::pase($nit)], 303);
        }

        self::recordarEnSesion($request, $nit);

        return redirect()->route($ruta, [], 303);
    }

    /* =====================================================================
     *  CLIENTES EMBED (tabla clientes_embed)
     * ===================================================================== */
 
    /** Busca o crea el registro del cliente. Nunca duplica (nit único). */
    private static function clientePorNit(string $nit): ClienteEmbed
    {
        try {
            return ClienteEmbed::firstOrCreate(
                ['nit' => $nit],
                ['token' => Str::random(48), 'activo' => true]
            );
        } catch (QueryException $e) {
            // Dos peticiones simultáneas del mismo NIT: gana la primera
            return ClienteEmbed::where('nit', $nit)->firstOrFail();
        }
    }
 
    /** Token permanente del cliente (enlace fijo ?c=...). Se crea solo la primera vez. */
    public static function tokenParaNit(string $nit): string
    {
        $cliente = self::clientePorNit($nit);
 
        if (!$cliente->token) {
            $cliente->token = Str::random(48);
            $cliente->save();
        }
 
        return (string) $cliente->token;
    }
 
    /** Registra la hora del último acceso (máx. una escritura por minuto). */
    public static function registrarAcceso(ClienteEmbed $cliente): void
    {
        if (!$cliente->ultimo_acceso || $cliente->ultimo_acceso->lt(now()->subMinute())) {
            $cliente->forceFill(['ultimo_acceso' => now()])->saveQuietly();
        }
    }
 
    /* =====================================================================
     *  SESIÓN (el NIT viaja "por debajo", en la cookie cifrada)
     * ===================================================================== */
 
    /** Guarda el NIT en sesión y deja rastro en clientes_embed. */
    public static function recordarEnSesion(Request $request, string $nit): void
    {
        $request->session()->put('embed_nit', $nit);
        $request->session()->put('embed_exp', now()->addHours(self::HORAS_SESION)->getTimestamp());
 
        self::registrarAcceso(self::clientePorNit($nit));
    }
 
    /** NIT guardado en sesión, o null si no hay / expiró. */
    public static function nitDesdeSesion(Request $request): ?string
    {
        $nit = $request->session()->get('embed_nit');
        $exp = (int) $request->session()->get('embed_exp', 0);
 
        return ($nit && $exp >= time()) ? (string) $nit : null;
    }
 
    /* =====================================================================
     *  PASE CIFRADO TEMPORAL (compatibilidad con enlaces ?t=... antiguos)
     * ===================================================================== */
 
    public static function pase(string $nit): string
    {
        return Crypt::encryptString(json_encode([
            'uso' => 'portal-clientes',
            'nit' => $nit,
            'exp' => now()->addHours(self::HORAS_PASE)->getTimestamp(),
        ]));
    }
 
    /* =====================================================================
     *  RESOLUCIÓN DEL NIT EN EL FORMULARIO EMBEBIDO
     * ===================================================================== */
 
    /**
     * NIT del cliente, en orden de prioridad:
     *   0. ?nit=    (enlace directo; se guarda en sesión y se redirige a la URL limpia)
 *   1. ?t=pase  (lo crea /portal al recibir el NIT por POST; cifrado, 12 h)
     *   2. ?c=token (enlace fijo por cliente, opcional)
     *   3. sesión   (respaldo)
     *   null        → formulario general sin historial
     */
    public static function nitDesdePase(Request $request): ?string
    {
        // Enlace directo ?nit=... (abierto en pestaña nueva desde Silogtran):
        // se cambia por el pase cifrado para que el NIT desaparezca de la URL.
        if ($request->query->has('nit')) {
            if (config('silogtran.embed_firma') || !$request->isMethod('GET')) {
                abort(403, 'El NIT debe enviarse por POST.');
            }

            $nit = preg_replace('/[^0-9\-]/', '', (string) $request->query('nit'));
            if (!preg_match('/^[0-9]{5,15}(-[0-9])?$/', $nit)) {
                abort(400, 'NIT de cliente no válido.');
            }

            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                self::entrar($request, $nit, (string) $request->route()->getName())
            );
        }

        // 1. Pase cifrado: no depende de cookies (Safari/Chrome las bloquean en iframes)
        if ($request->query->has('t')) {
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

        // 2. Enlace fijo por cliente (?c=token, opcional)
        if ($request->filled('c')) {
            $cliente = ClienteEmbed::where('token', (string) $request->query('c'))
                ->where('activo', true)
                ->first();

            abort_if(!$cliente, 403, 'Enlace no válido o desactivado.');

            self::registrarAcceso($cliente);

            return (string) $cliente->nit;
        }

        // 3. Sesión (respaldo)
        return self::nitDesdeSesion($request);
    }
}