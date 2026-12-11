<?php

namespace App\Http\Controllers;

use App\Mail\AccesoSolicitudesMail;
use App\Models\SilogtranCotizacion;
use App\Models\SilogtranPqrs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * "Mis solicitudes" para clientes (sin login).
 *
 * El cliente escribe su correo y recibe un enlace de acceso (firmado, vence en 7 días)
 * con el que ve SOLO las PQRS y cotizaciones radicadas con ese correo.
 * Nadie puede ver las solicitudes de otro sin tener acceso a su correo.
 * Plexa / Silogtran ve todas desde PlexaCore (con login).
 */
class MisSolicitudesController extends Controller
{
    private const DIAS_VIGENCIA = 7;

    /** GET /mis-solicitudes : formulario para pedir el enlace. */
    public function form()
    {
        return $this->vista(['modo' => 'form']);
    }

    /** POST /mis-solicitudes : envía el enlace de acceso al correo. */
    public function enviar(Request $request)
    {
        $validator = validator($request->all(), [
            'email' => 'required|email|max:150',
        ], [
            'email.required' => 'Escribe tu correo electrónico.',
            'email.email'    => 'Escribe un correo electrónico válido.',
        ]);

        if ($validator->fails()) {
            return $this->vista([
                'modo'   => 'form',
                'error'  => $validator->errors()->first('email'),
                'correo' => (string) $request->input('email'),
            ], 422);
        }

        $correo = mb_strtolower(trim($validator->validated()['email']));

        // Solo se envía si ese correo tiene solicitudes. La respuesta en pantalla es
        // siempre la misma, para no revelar qué correos están registrados.
        if ($this->pqrs($correo)->exists() || $this->cotizaciones($correo)->exists()) {
            $enlace = URL::temporarySignedRoute(
                'mis-solicitudes.ver',
                now()->addDays(self::DIAS_VIGENCIA),
                ['correo' => $correo]
            );

            \Illuminate\Support\defer(function () use ($correo, $enlace) {
                try {
                    Mail::to($correo)->send(new AccesoSolicitudesMail($enlace, self::DIAS_VIGENCIA));
                    Log::info("Mis solicitudes: enlace de acceso enviado a {$correo}");
                } catch (\Throwable $e) {
                    Log::error("Mis solicitudes: no se pudo enviar el enlace a {$correo}: " . $e->getMessage());
                }
            });
        }

        return $this->vista(['modo' => 'enviado', 'correo' => $correo]);
    }

    /** GET /mis-solicitudes/ver?correo=...&signature=... : listado del cliente. */
    public function ver(Request $request)
    {
        $correo = mb_strtolower(trim((string) $request->query('correo')));

        return $this->vista([
            'modo'         => 'lista',
            'correo'       => $correo,
            'pqrs'         => $this->pqrs($correo)->orderBy('created_at', 'desc')->get(),
            'cotizaciones' => $this->cotizaciones($correo)->orderBy('created_at', 'desc')->get(),
        ]);
    }

    private function pqrs(string $correo)
    {
        return SilogtranPqrs::query()->whereRaw('LOWER(email) = ?', [$correo]);
    }

    private function cotizaciones(string $correo)
    {
        return SilogtranCotizacion::query()->whereRaw('LOWER(email) = ?', [$correo]);
    }

    private function vista(array $datos, int $status = 200)
    {
        // Se puede mostrar dentro del portal de Silogtran (iframe), igual que los formularios
        $origenes = trim((string) config('silogtran.embed_origins'));

        return response()->view('mis_solicitudes', $datos, $status)
            ->header('Content-Security-Policy', "frame-ancestors 'self'" . ($origenes !== '' ? " {$origenes}" : ''))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
