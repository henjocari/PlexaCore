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
 
        return $nit;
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
     *   1. sesión   (flujo actual: POST /portal → redirect limpio)
     *   2. ?c=token (enlace fijo por cliente)
     *   3. ?t=pase  (enlace cifrado temporal antiguo)
     *   null        → formulario general sin historial
     */
    public static function nitDesdePase(Request $request): ?string
    {
        if ($request->query->has('nit')) {
            abort(403, 'El NIT debe enviarse por POST.');
        }
 
        // 1. Sesión (cookie cifrada; el NIT no viaja en la URL)
        $nit = self::nitDesdeSesion($request);
        if ($nit !== null) {
            return $nit;
        }
 
        // 2. Enlace fijo por cliente (token opaco)
        if ($request->filled('c')) {
            $cliente = ClienteEmbed::where('token', (string) $request->query('c'))
                ->where('activo', true)
                ->first();
 
            abort_if(!$cliente, 403, 'Enlace no válido o desactivado.');
 
            self::registrarAcceso($cliente);
 
            return (string) $cliente->nit;
        }
 
        // 3. Pase cifrado temporal (compatibilidad)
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