<?php

namespace App\Http\Controllers;

use App\Support\NotificadorPqrs;
use App\Models\SilogtranPqrs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;

class SilogtranPqrsController extends Controller
{
    /* =====================================================================
     *  VISTA INTERNA (PlexaCore, con login)
     * ===================================================================== */

    /**
     * Formulario PQRS + listado de solicitudes radicadas.
     */
    public function index(Request $request)
    {
        return view('silogtran_pqrs', $this->datosVista($request, null) + [
            'usuario' => Auth::user(),
            'embed'   => false,
        ]);
    }

    /**
     * Radica una nueva PQRS desde PlexaCore.
     */
    public function store(Request $request)
    {
        $data = $this->validador($request)->validate();

        $pqrs = $this->radicar($request, $data, null, Auth::id());

        return redirect()->route('silogtran.pqrs')
            ->with('pqrs_radicado', $pqrs->radicado)
            ->with('pqrs_tipo', $pqrs->tipo);
    }

    /**
     * Cambia el estado / registra respuesta de una PQRS.
     */
    public function gestionar(Request $request, $id)
    {
        // Solo Super Administrador / Administradores gestionan
        if (!in_array((int) Auth::user()->rol, [1, 2])) {
            return redirect()->route('silogtran.pqrs')
                ->with('error', 'No tienes permiso para gestionar PQRS.');
        }

        $data = $request->validate([
            'estado'    => ['required', Rule::in(SilogtranPqrs::ESTADOS)],
            'respuesta' => 'nullable|string|max:3000',
        ]);

        $pqrs = SilogtranPqrs::findOrFail($id);
        $estadoAnterior = $pqrs->estado;
        $respuestaAnterior = $pqrs->respuesta;
        $pqrs->update($data);

        // Notificar al solicitante solo si cambió el estado o la respuesta
        $mensaje = "La PQRS {$pqrs->radicado} fue actualizada a \"{$pqrs->estado}\".";
        if ($estadoAnterior !== $pqrs->estado || $respuestaAnterior !== $pqrs->respuesta) {
            // El correo sale justo después de responder (si falla, se marca con ⚠ en el listado)
            NotificadorPqrs::enSegundoPlano($pqrs, 'actualizada');
            $mensaje .= " Se notificará a {$pqrs->email}.";
        }

        return redirect()->route('silogtran.pqrs')->with('success', $mensaje);
    }

    /* =====================================================================
     *  VISTA EMBEBIDA EN SILOGTRAN (sin login, filtrada por NIT)
     *  GET  /silogtran/pqrs/embed?nit=900123456[&exp=...][&firma=...]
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
                $radicadoOk = SilogtranPqrs::where('nit_cliente', $nit)->where('radicado', $radicado)->first();
            } elseif (hash_equals(\App\Support\FirmaEmbed::firmar('radicado:' . $radicado), (string) $request->input('ok'))) {
                $radicadoOk = SilogtranPqrs::where('radicado', $radicado)->first();
            }
        }

        return $this->respuestaEmbed($request, $nit, [
            'radicadoOk' => $radicadoOk,
        ]);
    }

    public function embedStore(Request $request)
    {
        $nit = $this->nitAutorizado($request);

        // Dentro de un iframe el navegador no envía la cookie de sesión, así que los
        // errores no se pueden "flashear" con redirect: se vuelve a pintar la vista.
        $validator = $this->validador($request);
        if ($validator->fails()) {
            $request->flash();
            return $this->respuestaEmbed($request, $nit, [
                'errors' => (new ViewErrorBag)->put('default', $validator->errors()),
            ], 422);
        }

        $pqrs = $this->radicar($request, $validator->validated(), $nit, null);

        return redirect()->route('silogtran.pqrs.embed', $this->parametrosEmbed($request) + array_filter([
            'radicado' => $pqrs->radicado,
            'ok'       => $nit === null ? \App\Support\FirmaEmbed::firmar('radicado:' . $pqrs->radicado) : null,
        ]));
    }

    /* =====================================================================
     *  SEGUIMIENTO DESDE EL CORREO (enlace firmado, sin login)
     *  GET /pqrs/seguimiento/{radicado}?signature=...
     * ===================================================================== */

    public function seguimiento(string $radicado)
    {
        $pqrs = SilogtranPqrs::where('radicado', $radicado)->firstOrFail();

        return response()
            ->view('pqrs_seguimiento', ['p' => $pqrs])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * Enlace permanente y firmado a la página de seguimiento de una PQRS.
     */
    public static function urlSeguimiento(SilogtranPqrs $pqrs): string
    {
        return \Illuminate\Support\Facades\URL::signedRoute('pqrs.seguimiento', ['radicado' => $pqrs->radicado]);
    }

    /* =====================================================================
     *  AUXILIARES
     * ===================================================================== */

    /**
     * Valida el NIT de la URL (y su firma, si está activada en config/silogtran.php).
     * Sin NIT (enlace general) devuelve null: solo se puede radicar, sin ver historial.
     */
    private function nitAutorizado(Request $request): ?string
    {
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
                Log::warning("PQRS embed: firma inválida para NIT {$nit} desde {$request->ip()}");
                abort(403, 'Acceso no autorizado.');
            }
            if ($exp !== '' && (!ctype_digit($exp) || (int) $exp < time())) {
                abort(403, 'El enlace venció. Vuelve a ingresar desde Silogtran.');
            }
        }

        return $nit;
    }

    /** Parámetros que deben viajar en cada enlace/formulario de la vista embebida. */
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
        // Enlace general (sin NIT): no se muestra ninguna PQRS existente
        $vista = view('silogtran_pqrs', array_merge($this->datosVista($request, $nit, $nit === null), [
            'usuario'      => null,
            'embed'        => true,
            'nitCliente'   => $nit,
            'embedParams'  => $this->parametrosEmbed($request),
            'radicadoOk'   => null,
        ], $extra));

        // Solo Silogtran (y el propio sitio) pueden mostrar esta página en un iframe
        $origenes = trim((string) config('silogtran.embed_origins'));

        return response($vista, $status)
            ->header('Content-Security-Policy', "frame-ancestors 'self'" . ($origenes !== '' ? " {$origenes}" : ''));
    }

    /**
     * Listado, filtros y contadores. Con $nit solo se ven las PQRS de ese cliente.
     */
    private function datosVista(Request $request, ?string $nit, bool $ninguna = false): array
    {
        $base = fn () => SilogtranPqrs::query()
            ->when($nit, fn ($q) => $q->where('nit_cliente', $nit))
            ->when($ninguna, fn ($q) => $q->whereRaw('1 = 0'));

        $query = $base();

        if ($request->filled('busqueda')) {
            $b = $request->input('busqueda');
            $query->where(function ($q) use ($b) {
                $q->where('radicado', 'LIKE', "%{$b}%")
                  ->orWhere('nombre', 'LIKE', "%{$b}%")
                  ->orWhere('documento', 'LIKE', "%{$b}%")
                  ->orWhere('nit_cliente', 'LIKE', "%{$b}%")
                  ->orWhere('asunto', 'LIKE', "%{$b}%")
                  ->orWhere('manifiesto', 'LIKE', "%{$b}%");
            });
        }
        if ($request->filled('tipo'))   { $query->where('tipo', $request->input('tipo')); }
        if ($request->filled('estado')) { $query->where('estado', $request->input('estado')); }

        $pqrs = $query->orderBy('created_at', 'desc')->paginate(8)
            ->appends($request->except(['radicado', '_token', 'page']));

        $stats = [
            'total'    => $base()->count(),
            'radicado' => $base()->where('estado', 'Radicado')->count(),
            'gestion'  => $base()->where('estado', 'En Gestion')->count(),
            'cerrado'  => $base()->where('estado', 'Cerrado')->count(),
        ];

        return [
            'pqrs'       => $pqrs,
            'stats'      => $stats,
            'categorias' => SilogtranPqrs::CATEGORIAS,
            // Correos que fallaron al enviarse (solo se muestran a quien gestiona, en la vista interna)
            'fallosCorreo' => $nit ? [] : NotificadorPqrs::fallosDe($pqrs->pluck('id')),
        ];
    }

    /**
     * Validador del formulario + reglas de ubicación: en Colombia el departamento debe
     * existir y la ciudad debe pertenecer a ese departamento (DIVIPOLA).
     */
    private function validador(Request $request): \Illuminate\Validation\Validator
    {
        return Validator::make($request->all(), $this->reglas(), $this->mensajes())
            ->after(function ($v) use ($request) {
                if ($request->input('pais') !== 'Colombia') {
                    return;
                }
                $mapa = SilogtranPqrs::municipiosColombia();
                if (!$mapa) {
                    return; // sin el archivo de municipios no se puede verificar
                }
                $depto = (string) $request->input('departamento');
                if (!isset($mapa[$depto])) {
                    $v->errors()->add('departamento', 'Selecciona un departamento de la lista.');
                } elseif (!in_array((string) $request->input('ciudad'), $mapa[$depto], true)) {
                    $v->errors()->add('ciudad', "Selecciona un municipio de {$depto}.");
                }
            });
    }

    private function reglas(): array
    {
        return [
            'tipo'           => ['required', Rule::in(SilogtranPqrs::TIPOS)],
            'categoria'      => ['required', Rule::in(SilogtranPqrs::CATEGORIAS)],
            'prioridad'      => ['required', Rule::in(['Baja', 'Media', 'Alta'])],
            'nombre'         => 'required|string|max:150',
            'tipo_documento' => ['required', Rule::in(['CC', 'CE', 'NIT', 'PAS'])],
            'documento'      => 'required|string|max:30',
            'email'          => 'required|email|max:150',
            'telefono'       => 'nullable|string|max:30',
            'pais'           => ['required', Rule::in(SilogtranPqrs::PAISES)],
            'pais_otro'      => 'nullable|required_if:pais,Otro país|string|max:80',
            'departamento'   => 'required|string|max:80',
            'ciudad'         => 'required|string|max:80',
            'direccion'      => 'nullable|string|max:200',
            'producto_servicio' => ['required', Rule::in(SilogtranPqrs::PRODUCTOS)],
            'manifiesto'     => 'nullable|string|max:50',
            'asunto'         => 'required|string|max:150',
            'descripcion'    => 'required|string|min:20|max:3000',
            'adjunto'        => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx',
            'acepta'         => 'accepted',
        ];
    }

    private function mensajes(): array
    {
        return [
            'descripcion.min' => 'La descripción debe tener al menos 20 caracteres.',
            'acepta.accepted' => 'Debe aceptar la política de tratamiento de datos.',
            'adjunto.max'     => 'El archivo no puede superar 10 MB.',
            'pais.required'         => 'Indica el país.',
            'departamento.required' => 'Indica el departamento.',
            'ciudad.required'       => 'Indica la ciudad.',
            'producto_servicio.required' => 'Selecciona el producto o servicio.',
            'pais_otro.required_if' => 'Escribe el nombre del país.',
            'pais.in' => 'Selecciona un país de la lista.',
        ];
    }

    /**
     * Guarda la PQRS y el adjunto. Los correos (buzón + acuse) salen en segundo plano
     * justo después de responder, para que radicar sea inmediato.
     */
    private function radicar(Request $request, array $data, ?string $nit, $userId): SilogtranPqrs
    {
        unset($data['acepta']);

        // "Otro país": se guarda el nombre que escribió el usuario
        if (($data['pais'] ?? '') === 'Otro país') {
            $data['pais'] = trim((string) ($data['pais_otro'] ?? '')) ?: 'Otro país';
        }
        unset($data['pais_otro']);

        if ($request->hasFile('adjunto')) {
            $destino = public_path('archivos_pqrs');
            if (!File::isDirectory($destino)) {
                File::makeDirectory($destino, 0755, true);
            }
            $archivo = $request->file('adjunto');
            $nombreArchivo = time() . '_' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $archivo->getClientOriginalName());
            $archivo->move($destino, $nombreArchivo);
            $data['adjunto'] = $nombreArchivo;
        }

        $data['radicado']    = $this->generarRadicado($data['tipo']);
        $data['estado']      = 'Radicado';
        $data['user_id']     = $userId;
        $data['nit_cliente'] = $nit;

        $pqrs = SilogtranPqrs::create($data);

        // Buzón interno (PQRS_MAIL_TO) + acuse al solicitante, después de responder
        NotificadorPqrs::enSegundoPlano($pqrs, 'radicada');

        return $pqrs;
    }

    private function esGestor(): bool
    {
        return in_array((int) (Auth::user()->rol ?? 0), [1, 2]);
    }

    /**
     * Radicado con formato: PQRS-P-20261117-0001
     */
    private function generarRadicado(string $tipo): string
    {
        $fecha  = now()->format('Ymd');
        $prefijo = 'PQRS-' . strtoupper(substr($tipo, 0, 1)) . '-' . $fecha . '-';
        $consecutivo = SilogtranPqrs::whereDate('created_at', now()->toDateString())->count() + 1;

        do {
            $radicado = $prefijo . str_pad($consecutivo, 4, '0', STR_PAD_LEFT);
            $consecutivo++;
        } while (SilogtranPqrs::where('radicado', $radicado)->exists());

        return $radicado;
    }
}
