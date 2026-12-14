<?php

namespace App\Http\Controllers;

use App\Mail\CotizacionMail;
use App\Models\SilogtranCotizacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;

class SilogtranCotizacionController extends Controller
{
    /**
     * Super Administrador / Administradores ven y gestionan todas las solicitudes.
     * Los demás usuarios solo ven las que ellos mismos radicaron.
     */
    private function esGestor(): bool
    {
        return in_array((int) (Auth::user()->rol ?? 0), [1, 2]);
    }

    /* =====================================================================
     *  VISTA INTERNA (PlexaCore, con login)
     * ===================================================================== */

    public function index(Request $request)
    {
        $usuario = Auth::user();
        $base = function () {
            $q = SilogtranCotizacion::query();
            if (!$this->esGestor()) {
                $q->where('user_id', Auth::id());
            }
            return $q;
        };

        $empresaPrevia = SilogtranCotizacion::where('user_id', Auth::id())
            ->orderBy('created_at', 'desc')->value('empresa');

        return view('silogtran_cotizaciones', $this->datosVista($request, $base) + [
            'usuario'        => $usuario,
            'puedeGestionar' => $this->esGestor(),
            'empresaPrevia'  => $empresaPrevia,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->reglas(), $this->mensajes());

        $cotizacion = $this->radicar($data, null, Auth::id());

        return redirect()->route('silogtran.cotizaciones')
            ->with('cotizacion_radicado', $cotizacion->radicado);
    }

    /**
     * Servicio al Cliente cambia el estado y registra la tarifa / respuesta.
     */
    public function gestionar(Request $request, $id)
    {
        if (!$this->esGestor()) {
            return redirect()->route('silogtran.cotizaciones')
                ->with('error', 'No tienes permiso para gestionar cotizaciones.');
        }

        $data = $request->validate([
            'estado'    => ['required', Rule::in(SilogtranCotizacion::ESTADOS)],
            'respuesta' => 'nullable|string|max:3000',
        ]);

        $cotizacion = SilogtranCotizacion::findOrFail($id);
        $estadoAnterior = $cotizacion->estado;
        $respuestaAnterior = $cotizacion->respuesta;
        $cotizacion->update($data);

        $mensaje = "La cotización {$cotizacion->radicado} quedó en estado \"{$cotizacion->estado_texto}\".";
        if ($estadoAnterior !== $cotizacion->estado || $respuestaAnterior !== $cotizacion->respuesta) {
            $this->enviarEnSegundoPlano($cotizacion->id, [[[$cotizacion->email], 'actualizacion']]);
            $mensaje .= " Se notificará a {$cotizacion->email}.";
        }

        return redirect()->route('silogtran.cotizaciones')->with('success', $mensaje);
    }

    /* =====================================================================
     *  VISTA EMBEBIDA EN SILOGTRAN (sin login, filtrada por NIT)
     *  GET  /cotizaciones/embed?nit=900123456[&exp=...][&firma=...]
     *  Usa la misma clave y los mismos dominios que la PQRS (config/silogtran.php).
     * ===================================================================== */

    public function embed(Request $request)
    {
        $nit = $this->nitAutorizado($request);

        // Tras radicar se vuelve aquí con ?radicado=...; solo se muestra si es de este NIT
        // (en el enlace general, si trae el sello "ok" que se generó al radicar)
        $radicadoOk = null;
        if ($request->filled('radicado')) {
            $radicado = (string) $request->input('radicado');
            if ($nit !== null) {
                $radicadoOk = SilogtranCotizacion::where('nit_cliente', $nit)->where('radicado', $radicado)->value('radicado');
            } elseif (hash_equals(\App\Support\FirmaEmbed::firmar('radicado:' . $radicado), (string) $request->input('ok'))) {
                $radicadoOk = SilogtranCotizacion::where('radicado', $radicado)->value('radicado');
            }
        }

        return $this->respuestaEmbed($request, $nit, ['radicadoOk' => $radicadoOk]);
    }

    public function embedStore(Request $request)
    {
        $nit = $this->nitAutorizado($request);

        // Dentro del iframe no hay cookie de sesión: los errores se pintan directamente
        $validator = validator($request->all(), $this->reglas(), $this->mensajes());
        if ($validator->fails()) {
            $request->flash();
            return $this->respuestaEmbed($request, $nit, [
                'errors' => (new ViewErrorBag)->put('default', $validator->errors()),
            ], 422);
        }

        $cotizacion = $this->radicar($validator->validated(), $nit, null);

        return redirect()->route('silogtran.cotizaciones.embed', $this->parametrosEmbed($request) + array_filter([
            'radicado' => $cotizacion->radicado,
            'ok'       => $nit === null ? \App\Support\FirmaEmbed::firmar('radicado:' . $cotizacion->radicado) : null,
        ]));
    }

    /* =====================================================================
     *  AUXILIARES
     * ===================================================================== */

    private function reglas(): array
    {
        return [
            'empresa'       => 'required|string|min:2|max:150',
            'nombre'        => 'required|string|min:3|max:150',
            'email'         => 'required|email|max:150',
            'celular'       => ['required', 'string', 'max:30', 'regex:/^[0-9+\s()\-]{7,30}$/'],
            'origen'        => 'required|string|min:2|max:120',
            'destino'       => 'required|string|min:2|max:120',
            'ruta'          => 'required|string|min:3|max:255',
            'observaciones' => 'nullable|string|max:3000',
            'acepta'        => 'accepted',
        ];
    }

    private function mensajes(): array
    {
        return [
            'celular.regex'   => 'Ingresa un número de celular válido.',
            'acepta.accepted' => 'Debe aceptar la política de tratamiento de datos.',
        ];
    }

    /**
     * Guarda la solicitud y avisa a Servicio al Cliente y al cliente
     * (los correos salen después de responder, para no hacer esperar al usuario).
     */
    private function radicar(array $data, ?string $nit, $userId): SilogtranCotizacion
    {
        unset($data['acepta']);
        $data['radicado']    = $this->generarRadicado();
        $data['estado']      = 'Radicado';
        $data['nit_cliente'] = $nit;
        $data['user_id']     = $userId;

        $cotizacion = SilogtranCotizacion::create($data);

        $envios = [];
        $destinatarios = config('mail.cotizacion_to', []);
        if (!empty($destinatarios)) {
            $envios[] = [$destinatarios, 'empresa'];
        } else {
            Log::warning("Cotización {$cotizacion->radicado}: COTIZACION_MAIL_TO / PQRS_MAIL_TO no está configurado en el .env");
        }
        if (config('mail.cotizacion_acuse', true)) {
            $envios[] = [[$cotizacion->email], 'solicitante'];
        }
        $this->enviarEnSegundoPlano($cotizacion->id, $envios);

        return $cotizacion;
    }

    /** @param array<int, array{0: array, 1: string}> $envios [destinatarios, destino] */
    private function enviarEnSegundoPlano(int $id, array $envios): void
    {
        if (!$envios) {
            return;
        }

        \Illuminate\Support\defer(function () use ($id, $envios) {
            $c = SilogtranCotizacion::find($id);
            if (!$c) {
                return;
            }
            foreach ($envios as [$para, $destino]) {
                try {
                    Mail::to($para)->send(new CotizacionMail($c, $destino));
                    Log::info("Cotización {$c->radicado}: correo '{$destino}' enviado a " . implode(', ', $para));
                } catch (\Throwable $e) {
                    Log::error("Cotización {$c->radicado} - correo '{$destino}': " . $e->getMessage());
                }
            }
        });
    }

    /**
     * Listado, filtros y contadores sobre la consulta base recibida.
     */
    private function datosVista(Request $request, \Closure $base): array
    {
        $query = $base();

        if ($request->filled('busqueda')) {
            $b = $request->input('busqueda');
            $query->where(function ($q) use ($b) {
                $q->where('radicado', 'LIKE', "%{$b}%")
                  ->orWhere('empresa', 'LIKE', "%{$b}%")
                  ->orWhere('nombre', 'LIKE', "%{$b}%")
                  ->orWhere('nit_cliente', 'LIKE', "%{$b}%")
                  ->orWhere('origen', 'LIKE', "%{$b}%")
                  ->orWhere('destino', 'LIKE', "%{$b}%")
                  ->orWhere('ruta', 'LIKE', "%{$b}%");
            });
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        return [
            'cotizaciones' => $query->orderBy('created_at', 'desc')->paginate(8)
                ->appends($request->except(['radicado', '_token', 'page'])),
            'stats' => [
                'total'    => $base()->count(),
                'radicado' => $base()->where('estado', 'Radicado')->count(),
                'gestion'  => $base()->where('estado', 'En Gestion')->count(),
                'cotizado' => $base()->where('estado', 'Cotizado')->count(),
            ],
        ];
    }

    /**
     * Valida el NIT de la URL y, si hay clave configurada, su firma
     * (misma regla que el PQRS embebido).
     */
    private function nitAutorizado(Request $request): ?string
    {
        // Sin NIT (enlace general): solo se puede solicitar, sin ver historial
        if (!$request->query->has('nit') && !$request->request->has('nit')) {
            return null;
        }

        $nit = preg_replace('/[^0-9\-]/', '', (string) $request->query('nit', $request->input('nit', '')));

        if (!preg_match('/^[0-9]{5,15}(-[0-9])?$/', $nit)) {
            abort(400, 'NIT de cliente no válido.');
        }

        // Por defecto basta con el NIT; la firma solo se exige con SILOGTRAN_EMBED_FIRMA=true
        if (config('silogtran.embed_firma')) {
            $secreto = \App\Support\FirmaEmbed::clave();
            $exp   = (string) $request->query('exp', $request->input('exp', ''));
            $firma = (string) $request->query('firma', $request->input('firma', ''));
            $base  = $exp !== '' ? "{$nit}|{$exp}" : $nit;

            if (!hash_equals(hash_hmac('sha256', $base, $secreto), $firma)) {
                Log::warning("Cotización embed: firma inválida para NIT {$nit} desde {$request->ip()}");
                abort(403, 'Acceso no autorizado.');
            }
            if ($exp !== '' && (!ctype_digit($exp) || (int) $exp < time())) {
                abort(403, 'El enlace venció. Vuelve a ingresar desde Silogtran.');
            }
        }

        return $nit;
    }

    private function parametrosEmbed(Request $request): array
    {
        return array_filter([
            'nit'   => $request->input('nit'),
            'exp'   => $request->input('exp'),
            'firma' => $request->input('firma'),
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function respuestaEmbed(Request $request, ?string $nit, array $extra = [], int $status = 200)
    {
        // Enlace general (sin NIT): no se muestra ninguna solicitud existente
        $base = $nit === null
            ? fn () => SilogtranCotizacion::query()->whereRaw('1 = 0')
            : fn () => SilogtranCotizacion::query()->where('nit_cliente', $nit);

        // Para precargar "Cliente o empresa" con lo que este NIT usó la última vez
        $empresaPrevia = $base()->orderBy('created_at', 'desc')->value('empresa');

        $vista = view('silogtran_cotizaciones', array_merge($this->datosVista($request, $base), [
            'usuario'        => null,
            'puedeGestionar' => false,
            'empresaPrevia'  => $empresaPrevia,
            'embed'          => true,
            'nitCliente'     => $nit,
            'embedParams'    => $this->parametrosEmbed($request),
            'radicadoOk'     => null,
        ], $extra));

        $origenes = trim((string) config('silogtran.embed_origins'));

        return response($vista, $status)
            ->header('Content-Security-Policy', "frame-ancestors 'self'" . ($origenes !== '' ? " {$origenes}" : ''))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * Radicado con formato: COT-20261118-0001
     */
    private function generarRadicado(): string
    {
        $prefijo = 'COT-' . now()->format('Ymd') . '-';
        $consecutivo = SilogtranCotizacion::whereDate('created_at', now()->toDateString())->count() + 1;

        do {
            $radicado = $prefijo . str_pad($consecutivo, 4, '0', STR_PAD_LEFT);
            $consecutivo++;
        } while (SilogtranCotizacion::where('radicado', $radicado)->exists());

        return $radicado;
    }
}
