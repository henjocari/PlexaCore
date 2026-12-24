<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SilogtranSyncController extends Controller
{
    private string $baseUrl = 'https://plexa.colombiasoftware.net/index.php';

    private function validarTokenInterno(Request $request): void
    {
        abort_if($request->header('X-Sync-Token') !== config('services.silogtran.sync_token'), 401, 'No autorizado');
    }

    private function getSilogtranToken(): string
    {
        return Cache::remember('silogtran_api_token', now()->addHours(40), function () {
            $res = Http::asForm()->post("{$this->baseUrl}?api=servicio.Seguridad.login", [
                'usuario_login'    => config('services.silogtran.user'),
                'usuario_password' => config('services.silogtran.password'),
            ])->throw()->json();

            return $res['data']['token'];
        });
    }

    public function syncManifiestos(Request $request)
    {
        set_time_limit(300);

        try {
            $fechaMinima = $request->query('fecha_desde') ?? DB::selectOne("
                SELECT COALESCE(
                    (SELECT MIN(fecha) FROM silogtran_api_manifiestos WHERE estado = 'ACTIVO'),
                    (SELECT MAX(fecha) FROM silogtran_api_manifiestos),
                    '2025-01-01'
                ) AS fecha_inicio
            ")->fecha_inicio;

            $inicio = Carbon::parse($fechaMinima);
            $fin    = $request->filled('fecha_hasta') ? Carbon::parse($request->query('fecha_hasta')) : Carbon::today();
            $token  = $this->getSilogtranToken();
            $total  = 0;

            while ($inicio->lte($fin)) {
                $bloqueFin = $inicio->copy()->addDays(4)->min($fin);

                $response = Http::withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarInformes", [
                    'modulo'         => '3',
                    'fecha_inicial'  => $inicio->format('Y-m-d'),
                    'fecha_final'    => $bloqueFin->format('Y-m-d'),
                    'codigo'         => '',
                    'cliente_codigo' => '',
                    'limite'         => '300',
                ]);

                if ($response->status() === 401) {
                    Cache::forget('silogtran_api_token');
                    $token = $this->getSilogtranToken();
                    continue;
                }

                $manifiestos = $response->json('data.manifiestos') ?? [];

                if (!empty($manifiestos)) {
                    $filas = array_map(fn ($r) => $this->transformarFila($r), $manifiestos);
                    $columnasActualizar = array_diff(array_keys($filas[0]), ['manifiesto', 'remesa_codigo']);
                    DB::table('silogtran_api_manifiestos')->upsert($filas, ['manifiesto', 'remesa_codigo'], $columnasActualizar);
                    $total += count($filas);
                }

                $inicio->addDays(5);
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de manifiestos completada',
                'resultado' => [
                    'fecha_desde' => $fechaMinima,
                    'fecha_hasta' => $fin->format('Y-m-d'),
                    'procesados'  => $total,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }

    private function transformarFila(array $r): array
    {
        $num = fn ($val, $default = null) => is_numeric($val) ? (float) $val : $default;

        $cantidad    = $num($r['cantidad'] ?? null, 0);
        $peso        = $num($r['peso'] ?? null, 0);
        $fleteRemesa = $num($r['fleteRemesa'] ?? null);
        $fleteNeto   = $num($r['fleteNeto'] ?? null, 0);
        $tipoOp      = $r['tipoOperacion'] ?? '';

        // Limpiar poseedor ("NIT-NOMBRE" -> "NOMBRE")
        $poseedor = $r['poseedor'] ?? null;
        if ($poseedor && str_contains($poseedor, '-')) {
            $poseedor = trim(explode('-', $poseedor, 2)[1]);
        }

        // $ Tarifa
        $tarifaValor = 0;
        if ($fleteRemesa !== null) {
            if (in_array($tipoOp, ['PGR', 'TRANSPORTE LIQUIDO'], true) && $cantidad != 0) {
                $tarifaValor = round($fleteRemesa / $cantidad, 0);
            } elseif (str_starts_with($tipoOp, 'GLP') && $peso != 0) {
                $tarifaValor = round($fleteRemesa / $peso, 0);
            }
        }

        // $ Flete
        $fleteValor = 0;
        if ($tipoOp === 'PGR') {
            $fleteValor = round($fleteNeto, 0);
        } elseif ($tipoOp === 'TRANSPORTE LIQUIDO' && $cantidad != 0) {
            $fleteValor = round($fleteNeto / $cantidad, 0);
        } elseif (str_starts_with($tipoOp, 'GLP') && $peso != 0) {
            $fleteValor = round($fleteNeto / $peso, 0);
        }

        // Margen
        $margen = ($fleteRemesa !== null && $fleteRemesa != 0) ? (1 - ($fleteNeto / $fleteRemesa)) : null;

        $fecha = $r['fecha'] ?? null;
        $hora  = $r['hora'] ?? null;

        return [
            'empresa'                   => $r['empresa'] ?? null,
            'manifiesto'                => (string) ($r['manifiesto'] ?? ''),
            'remesa_codigo'             => (string) ($r['remesaCodigo'] ?? ''),
            'muc'                       => $r['muc'] ?? null,
            'fecha'                     => $fecha,
            'hora'                      => $hora,
            'fecha_hora'                => ($fecha && $hora) ? "{$fecha} {$hora}" : null,
            'estado'                    => $r['estado'] ?? null,
            'placa'                     => $r['placa'] ?? null,
            'trailer'                   => $r['trailer'] ?? null,
            'cliente'                   => $r['cliente'] ?? null,
            'tipo_operacion'            => $tipoOp ?: null,
            'origen'                    => $r['origen'] ?? null,
            'destino'                   => $r['destino'] ?? null,
            'producto'                  => $r['producto'] ?? null,
            'cantidad'                  => $cantidad,
            'peso'                      => $peso,
            'kilometraje'               => $num($r['kilometraje'] ?? null),
            'flete_remesa'              => $fleteRemesa,
            'tarifa_valor'              => $tarifaValor,
            'flete_neto'                => $fleteNeto,
            'flete_valor'               => $fleteValor,
            'anticipo'                  => $num($r['anticipo'] ?? null, 0),
            'saldo_pagar'               => $num($r['saldoPagar'] ?? null, 0),
            'kilos'                     => $num($r['kilos'] ?? null),
            'utilidad'                  => $num($r['utilidad'] ?? null),
            'margen'                    => $margen,
            'conductor'                 => $r['conductor'] ?? null,
            'id_conductor'              => $r['idConductor'] ?? null,
            'celular'                   => $r['celular'] ?? null,
            'telefono_conductor'        => $r['telefonoConductor'] ?? null,
            'conductor2'                => $r['conductor2'] ?? null,
            'id_conductor2'             => $r['idConductor2'] ?? null,
            'poseedor'                  => $poseedor,
            'id_poseedor'               => $r['idPoseedor'] ?? null,
            'contenedor_codigo'         => $r['contenedorCodigo'] ?? null,
            'iteremcon_fecha_devolucion'=> $r['iteremconFechadevolucion'] ?? null,
            'cumplido_fecha_creacion'   => $r['cumplidoFechaCreacion'] ?? null,
            'descripcion_item_remesa'   => $r['descripcionItemRemesa'] ?? null,
            'legalizacion'              => $r['legalizacion'] ?? null,
            'codigo_ministerio'         => $r['codigoMinisterio'] ?? null,
            'rete_ica'                  => $num($r['reteIca'] ?? null),
            'rete_fuente'               => $num($r['reteFuente'] ?? null),
            'asiscar'                   => $num($r['asiscar'] ?? null),
            'man_descuento'             => $num($r['manDescuento'] ?? null),
            'codigo_ruta'               => $r['codigoRuta'] ?? null,
            'tiempo_ruta'               => $r['tiempoRuta'] ?? null,
            'valor_de_combustible'      => $num($r['valorDeCombustible'] ?? null),
            'manifiesto_guia'           => $r['manifiestoGuia'] ?? null,
            'manifiesto_pedido'         => $r['manifiestoPedido'] ?? null,
            'usuario_creador'           => $r['usuarioCreador'] ?? null,
            'cedula_usuario_creador'    => $r['cedulaUsuarioCreador'] ?? null,
            'tarifa_codigo'             => $r['tarifaCodigo'] ?? null,
            'flete_codigo'              => $r['fleteCodigo'] ?? null,
            'latitud_origen'            => $r['latitudOrigen'] ?? null,
            'longitud_origen'           => $r['longitudOrigen'] ?? null,
            'latitud_destino'           => $r['latitudDestino'] ?? null,
            'longitud_destino'          => $r['longitudDestino'] ?? null,
            'codigo_remitente'          => $r['codigoRemitente'] ?? null,
            'remitente'                 => $r['remitente'] ?? null,
            'latitud_remitente'         => $r['latitudRemitente'] ?? null,
            'longitud_remitente'        => $r['longitudRemitente'] ?? null,
            'codigo_destinatario'       => $r['codigoDestinatario'] ?? null,
            'destinatario'              => $r['destinatario'] ?? null,
            'latitud_destinatario'      => $r['latitudDestinatario'] ?? null,
            'longitud_destinatario'     => $r['longitudDestinatario'] ?? null,
        ];
    }

    public function getManifiestosBI(Request $request)
    {
        $this->validarTokenInterno($request);

        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_manifiestos')
                ->orderByDesc('fecha')
                ->orderByDesc('hora')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'manifiestos.json', ['Content-Type' => 'application/json']);
    }
    public function syncRemesas(Request $request)
    {
        set_time_limit(300);

        try {
            // Toma el manifiesto ACTIVO más antiguo para cubrir todos los pendientes hasta hoy
            // (si quieres estrictamente el más reciente, cambia MIN(fecha) por MAX(fecha))
            $fechaMinima = $request->query('fecha_desde') ?? DB::selectOne("
                SELECT COALESCE(
                    (SELECT MIN(fecha) FROM silogtran_api_manifiestos WHERE estado = 'ACTIVO'),
                    (SELECT MAX(fecha) FROM silogtran_api_manifiestos),
                    ?
                ) AS fecha_inicio
            ", [Carbon::today()->subMonths(2)->format('Y-m-d')])->fecha_inicio;

            $inicio    = Carbon::parse($fechaMinima);
            $fin       = $request->filled('fecha_hasta') ? Carbon::parse($request->query('fecha_hasta')) : Carbon::today();
            $token     = $this->getSilogtranToken();
            $total     = 0;
            $ultimoMsg = null;
            $reintento = false;

            $columnasBase = array_diff(Schema::getColumnListing('silogtran_api_remesas'), ['id', 'created_at']);
            $plantilla    = array_fill_keys($columnasBase, null);
            $ahora        = now();

            while ($inicio->lte($fin)) {
                // Bloques de 3 días para no superar el límite de 300 remesas por consulta
                $bloqueFin = $inicio->copy()->addDays(2)->min($fin);

                $response = Http::withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarInformes", [
                    'modulo'         => '2',
                    'fecha_inicial'  => $inicio->format('Y-m-d'),
                    'fecha_final'    => $bloqueFin->format('Y-m-d'),
                    'codigo'         => '',
                    'cliente_codigo' => '',
                    'limite'         => '300',
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) === false) {
                    return response()->json([
                        'status'     => 'error',
                        'mensaje'    => "Silogtran rechazó el bloque {$inicio->format('Y-m-d')} a {$bloqueFin->format('Y-m-d')}: {$ultimoMsg}",
                        'procesados' => $total,
                    ], 422);
                }

                $remesas = $json['data']['remesas'] ?? [];

                if (!empty($remesas)) {
                    $filas = [];
                    foreach ($remesas as $r) {
                        $fila = $this->transformarFilaRemesa($r, $plantilla, $ahora);
                        if (($fila['remesa_codigo'] ?? '') !== '') {
                            $filas[] = $fila;
                        }
                    }

                    if (!empty($filas)) {
                        $columnasActualizar = array_diff(array_keys($filas[0]), ['remesa_codigo']);
                        foreach (array_chunk($filas, 500) as $lote) {
                            DB::table('silogtran_api_remesas')->upsert($lote, ['remesa_codigo'], $columnasActualizar);
                            $total += count($lote);
                        }
                    }
                }

                $inicio->addDays(3);
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de remesas completada',
                'resultado' => [
                    'fecha_desde'   => $fechaMinima,
                    'fecha_hasta'   => $fin->format('Y-m-d'),
                    'procesados'    => $total,
                    'silogtran_msg' => $ultimoMsg,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }

    private function transformarFilaRemesa(array $r, array $plantilla, $ahora): array
    {
        $datos = [];

        foreach ($r as $key => $val) {
            if (is_array($val)) {
                continue;
            }

            $col = Str::snake($key);

            if (is_string($val)) {
                $val = trim($val);
                if ($val === '' || $val === '0000-00-00' || $val === '0000-00-00 00:00:00') {
                    $val = null;
                }
            }

            $datos[$col] = $val;
        }

        $datos['remesa_codigo'] = trim((string) ($r['remesaCodigo'] ?? $datos['remesa_codigo'] ?? ''));

        if (!empty($datos['remesa_fecha_creacion'])) {
            try {
                $datos['remesa_fecha_creacion'] = Carbon::parse($datos['remesa_fecha_creacion'])->toDateString();
            } catch (\Throwable $e) {
                $datos['remesa_fecha_creacion'] = null;
            }
        }

        if (array_key_exists('updated_at', $plantilla)) {
            $datos['updated_at'] = $ahora;
        }

        return array_merge($plantilla, array_intersect_key($datos, $plantilla));
    }

    public function getRemesasBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_remesas')
                ->orderByDesc('remesa_fecha_creacion')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'remesas.json', ['Content-Type' => 'application/json']);
    }

    public function syncLiquidaciones(Request $request)
    {
        set_time_limit(300);

        try {
            $fechaMinima = $request->query('fecha_desde')
                ?? $request->query('desde')
                ?? Carbon::today()->subDays(10)->format('Y-m-d');

            $inicio = Carbon::parse($fechaMinima);
            $fin    = $request->filled('fecha_hasta')
                ? Carbon::parse($request->query('fecha_hasta'))
                : ($request->filled('hasta') ? Carbon::parse($request->query('hasta')) : Carbon::today());

            $token     = $this->getSilogtranToken();
            $total     = 0;
            $ultimoMsg = null;
            $reintento = false;

            while ($inicio->lte($fin)) {
                $bloqueFin = $inicio->copy()->addDays(9)->min($fin);

                $response = Http::timeout(60)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarInformes", [
                    'modulo'            => '101',
                    'fecha_inicial'     => $inicio->format('Y-m-d'),
                    'fecha_final'       => $bloqueFin->format('Y-m-d'),
                    'codigo'            => '',
                    'manifiesto_codigo' => '',
                    'limite'            => '300',
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) === false) {
                    return response()->json([
                        'status'     => 'error',
                        'mensaje'    => "Silogtran rechazó el bloque {$inicio->format('Y-m-d')} a {$bloqueFin->format('Y-m-d')}: {$ultimoMsg}",
                        'procesados' => $total,
                    ], 422);
                }

                $data  = $json['data'] ?? [];
                $lista = $data['liquidaciones'] ?? $data['datos'] ?? $data['reporte'] ?? (is_array($data) ? reset($data) : []);

                if (is_array($lista) && !empty($lista)) {
                    $filas = [];
                    $ahora = now();

                    foreach ($lista as $item) {
                        $codLiq = trim((string) ($item['codigoLiquidacion'] ?? ''));
                        if ($codLiq === '') {
                            continue;
                        }

                        $base = [
                            'codigo_liquidacion' => $codLiq,
                            'vale'               => $item['vale'] ?? null,
                            'tipo_pago'          => $item['tipoPago'] ?? null,
                            'poseedor'           => $item['poseedor'] ?? null,
                            'beneficiario'       => $item['beneficiario'] ?? null,
                            'observacion'        => $item['observacion'] ?? null,
                            'valor_bruto'        => is_numeric($item['valorBruto'] ?? null) ? (float) $item['valorBruto'] : null,
                            'descuentos'         => is_numeric($item['descuentos'] ?? null) ? (float) $item['descuentos'] : null,
                            'descuentos_cartera' => is_numeric($item['descuentosCartera'] ?? null) ? (float) $item['descuentosCartera'] : null,
                            'valor_total'        => is_numeric($item['valorTotal'] ?? null) ? (float) $item['valorTotal'] : null,
                            'fecha_creacion'     => !empty($item['fechaCreacion']) ? Carbon::parse($item['fechaCreacion'])->toDateString() : null,
                            'updated_at'         => $ahora,
                        ];

                        $manifiestos = is_array($item['manifiestos'] ?? null) ? $item['manifiestos'] : [];

                        if (empty($manifiestos)) {
                            $filas[] = array_merge($base, [
                                'manifiesto_codigo'    => '',
                                'manifiesto_valor'     => null,
                                'manifiesto_poseedor'  => null,
                                'manifiesto_conductor' => null,
                                'manifiesto_vehiculo'  => null,
                                'manifiesto_fecha'     => null,
                            ]);
                        } else {
                            foreach ($manifiestos as $m) {
                                $filas[] = array_merge($base, [
                                    'manifiesto_codigo'    => trim((string) ($m['codigoManifiesto'] ?? '')),
                                    'manifiesto_valor'     => is_numeric($m['valor'] ?? null) ? (float) $m['valor'] : null,
                                    'manifiesto_poseedor'  => $m['poseedor'] ?? null,
                                    'manifiesto_conductor' => $m['conductor'] ?? null,
                                    'manifiesto_vehiculo'  => $m['vehiculo'] ?? null,
                                    'manifiesto_fecha'     => !empty($m['fecha']) ? Carbon::parse($m['fecha'])->toDateString() : null,
                                ]);
                            }
                        }
                    }

                    foreach (array_chunk($filas, 500) as $lote) {
                        $columnasActualizar = array_diff(array_keys($lote[0]), ['codigo_liquidacion', 'manifiesto_codigo']);
                        DB::table('silogtran_api_liquidaciones')->upsert($lote, ['codigo_liquidacion', 'manifiesto_codigo'], $columnasActualizar);
                        $total += count($lote);
                    }
                }

                $inicio->addDays(10);
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de liquidaciones completada',
                'resultado' => [
                    'fecha_desde'   => $fechaMinima,
                    'fecha_hasta'   => $fin->format('Y-m-d'),
                    'procesados'    => $total,
                    'silogtran_msg' => $ultimoMsg,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }

    public function getLiquidacionesBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_liquidaciones')
                ->orderByDesc('fecha_creacion')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'liquidaciones.json', ['Content-Type' => 'application/json']);
    }

    public function syncTarifas(Request $request)
    {
        set_time_limit(300);

        try {
            $fechaMinima = $request->query('fecha_desde')
                ?? $request->query('desde')
                ?? Carbon::today()->subDays(30)->format('Y-m-d');

            $inicio = Carbon::parse($fechaMinima);
            $fin    = $request->filled('fecha_hasta')
                ? Carbon::parse($request->query('fecha_hasta'))
                : ($request->filled('hasta') ? Carbon::parse($request->query('hasta')) : Carbon::today());

            $token     = $this->getSilogtranToken();
            $total     = 0;
            $ultimoMsg = null;
            $reintento = false;

            while ($inicio->lte($fin)) {
                $bloqueFin = $inicio->copy()->addDays(29)->min($fin);

                $response = Http::timeout(60)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarInformes", [
                    'modulo'         => '72',
                    'fecha_inicial'  => $inicio->format('Y-m-d'),
                    'fecha_final'    => $bloqueFin->format('Y-m-d'),
                    'codigo'         => '',
                    'cliente_codigo' => '',
                    'lista_precios'  => '',
                    'limite'         => '300',
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) === false) {
                    return response()->json([
                        'status'     => 'error',
                        'mensaje'    => "Silogtran rechazó el bloque {$inicio->format('Y-m-d')} a {$bloqueFin->format('Y-m-d')}: {$ultimoMsg}",
                        'procesados' => $total,
                    ], 422);
                }

                $tarifas = $json['data']['tarifas'] ?? [];

                if (!empty($tarifas)) {
                    $filas = [];
                    $ahora = now();

                    foreach ($tarifas as $r) {
                        $codTarifa = trim((string) ($r['codigoTarifa'] ?? ''));
                        if ($codTarifa === '') {
                            continue;
                        }

                        $filas[] = [
                            'codigo_tarifa'  => $codTarifa,
                            'cliente'        => $r['cliente'] ?? null,
                            'tipo_tarifa'    => $r['tipoTarifa'] ?? null,
                            'ciudad_origen'  => $r['ciudadOrigen'] ?? null,
                            'ciudad_destino' => $r['ciudadDestino'] ?? null,
                            'clase_vehiculo' => $r['claseVehiculo'] ?? null,
                            'tipo_viaje'     => $r['tipoViaje'] ?? null,
                            'valor_tarifa'   => is_numeric($r['valorTarifa'] ?? null) ? (float) $r['valorTarifa'] : null,
                            'producto'       => $r['producto'] ?? null,
                            'estado'         => $r['estado'] ?? null,
                            'lista_precios'  => $r['listaPrecios'] ?? null,
                            'updated_at'     => $ahora,
                        ];
                    }

                    if (!empty($filas)) {
                        foreach (array_chunk($filas, 500) as $lote) {
                            $columnasActualizar = array_diff(array_keys($lote[0]), ['codigo_tarifa']);
                            DB::table('silogtran_api_tarifas')->upsert($lote, ['codigo_tarifa'], $columnasActualizar);
                            $total += count($lote);
                        }
                    }
                }

                $inicio->addDays(30);
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de tarifas completada',
                'resultado' => [
                    'fecha_desde'   => $fechaMinima,
                    'fecha_hasta'   => $fin->format('Y-m-d'),
                    'procesados'    => $total,
                    'silogtran_msg' => $ultimoMsg,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
                'linea'   => $e->getLine(),
            ], 500);
        }
    }

    public function getTarifasBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_tarifas')
                ->orderBy('codigo_tarifa')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'tarifas.json', ['Content-Type' => 'application/json']);
    }

    public function syncFletes(Request $request)
    {
        set_time_limit(300);

        try {
            $fechaMinima = $request->query('fecha_desde')
                ?? $request->query('desde')
                ?? Carbon::today()->subDays(30)->format('Y-m-d');

            $inicio = Carbon::parse($fechaMinima);
            $fin    = $request->filled('fecha_hasta')
                ? Carbon::parse($request->query('fecha_hasta'))
                : ($request->filled('hasta') ? Carbon::parse($request->query('hasta')) : Carbon::today());

            $token     = $this->getSilogtranToken();
            $total     = 0;
            $ultimoMsg = null;
            $reintento = false;

            while ($inicio->lte($fin)) {
                $bloqueFin = $inicio->copy()->addDays(29)->min($fin);

                $response = Http::timeout(60)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarInformes", [
                    'modulo'         => '80',
                    'fecha_inicial'  => $inicio->format('Y-m-d'),
                    'fecha_final'    => $bloqueFin->format('Y-m-d'),
                    'codigo'         => '',
                    'cliente_codigo' => '',
                    'limite'         => '300',
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) === false) {
                    return response()->json([
                        'status'     => 'error',
                        'mensaje'    => "Silogtran rechazó el bloque {$inicio->format('Y-m-d')} a {$bloqueFin->format('Y-m-d')}: {$ultimoMsg}",
                        'procesados' => $total,
                    ], 422);
                }

                $fletes = $json['data']['fletes'] ?? [];

                if (!empty($fletes)) {
                    $filas = [];
                    $ahora = now();

                    foreach ($fletes as $r) {
                        $codFlete = trim((string) ($r['codigoFlete'] ?? ''));
                        if ($codFlete === '') {
                            continue;
                        }

                        $filas[] = [
                            'codigo_flete'           => $codFlete,
                            'cliente'                => $r['cliente'] ?? null,
                            'tipo_flete'             => $r['tipoFlete'] ?? null,
                            'ruta'                   => $r['ruta'] ?? null,
                            'clase_vehiculo'         => $r['claseVehiculo'] ?? null,
                            'indicacion_ruta'        => $r['indicacionRuta'] ?? null,
                            'valor_flete'            => is_numeric($r['valorFlete'] ?? null) ? (float) $r['valorFlete'] : null,
                            'flete_ministerio'       => is_numeric($r['fleteMinisterio'] ?? null) ? (int) $r['fleteMinisterio'] : null,
                            'anticipo'               => is_numeric($r['anticipo'] ?? null) ? (float) $r['anticipo'] : null,
                            'producto'               => $r['producto'] ?? null,
                            'configuracion_vehiculo' => $r['configuracionVehiculo'] ?? null,
                            'estado'                 => $r['estado'] ?? null,
                            'updated_at'             => $ahora,
                        ];
                    }

                    if (!empty($filas)) {
                        foreach (array_chunk($filas, 500) as $lote) {
                            $columnasActualizar = array_diff(array_keys($lote[0]), ['codigo_flete']);
                            DB::table('silogtran_api_fletes')->upsert($lote, ['codigo_flete'], $columnasActualizar);
                            $total += count($lote);
                        }
                    }
                }

                $inicio->addDays(30);
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de fletes completada',
                'resultado' => [
                    'fecha_desde'   => $fechaMinima,
                    'fecha_hasta'   => $fin->format('Y-m-d'),
                    'procesados'    => $total,
                    'silogtran_msg' => $ultimoMsg,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
                'linea'   => $e->getLine(),
            ], 500);
        }
    }

    public function getFletesBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_fletes')
                ->orderBy('codigo_flete')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'fletes.json', ['Content-Type' => 'application/json']);
    }

    public function syncRutas(Request $request)
    {
        set_time_limit(300);

        try {
            $fechaMinima = $request->query('fecha_desde')
                ?? $request->query('desde')
                ?? Carbon::today()->subDays(30)->format('Y-m-d');

            $inicio = Carbon::parse($fechaMinima);
            $fin    = $request->filled('fecha_hasta')
                ? Carbon::parse($request->query('fecha_hasta'))
                : ($request->filled('hasta') ? Carbon::parse($request->query('hasta')) : Carbon::today());

            $token     = $this->getSilogtranToken();
            $total     = 0;
            $ultimoMsg = null;
            $reintento = false;

            while ($inicio->lte($fin)) {
                $bloqueFin = $inicio->copy()->addDays(29)->min($fin);

                $response = Http::timeout(60)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarInformes", [
                    'modulo'         => '67',
                    'fecha_inicial'  => $inicio->format('Y-m-d'),
                    'fecha_final'    => $bloqueFin->format('Y-m-d'),
                    'codigo'         => '',
                    'ciudad_origen'  => '',
                    'ciudad_destino' => '',
                    'tipo_ruta'      => '1',
                    'limite'         => '300',
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) === false) {
                    return response()->json([
                        'status'     => 'error',
                        'mensaje'    => "Silogtran rechazó el bloque {$inicio->format('Y-m-d')} a {$bloqueFin->format('Y-m-d')}: {$ultimoMsg}",
                        'procesados' => $total,
                    ], 422);
                }

                $rutas = $json['data']['rutas'] ?? [];

                if (!empty($rutas)) {
                    $filas = [];
                    $ahora = now();

                    foreach ($rutas as $r) {
                        $codRuta = trim((string) ($r['codigoRuta'] ?? ''));
                        if ($codRuta === '') {
                            continue;
                        }

                        $pcs    = (is_array($r['puestosControl'] ?? null) && !empty($r['puestosControl'])) ? $r['puestosControl'] : [null];
                        $peajes = (is_array($r['peajes'] ?? null) && !empty($r['peajes'])) ? $r['peajes'] : [null];

                        foreach ($pcs as $pc) {
                            $nombrePc = is_array($pc) ? trim((string) ($pc['nombrePuesto'] ?? '')) : '';

                            // 1. Validar que latitud y longitud estén en rango geográfico real
                            $lat = (is_array($pc) && is_numeric($pc['latitud'] ?? null)) ? (float) $pc['latitud'] : null;
                            $lng = (is_array($pc) && is_numeric($pc['longitud'] ?? null)) ? (float) $pc['longitud'] : null;

                            if ($lat !== null && ($lat < -90 || $lat > 90)) $lat = null;
                            if ($lng !== null && ($lng < -180 || $lng > 180)) $lng = null;

                            foreach ($peajes as $pj) {
                                $nombrePeaje = is_array($pj) ? trim((string) ($pj['nombre'] ?? '')) : '';
                                $claveUnica  = "{$codRuta}|{$nombrePc}|{$nombrePeaje}";

                                $filas[$claveUnica] = [
                                    'codigo_ruta'       => $codRuta,
                                    'ciudad_origen'     => $r['ciudadOrigen'] ?? null,
                                    'ciudad_destino'    => $r['ciudadDestino'] ?? null,
                                    'indicacion'        => $r['indicacion'] ?? null,
                                    'kilometraje'       => is_numeric($r['kilometraje'] ?? null) ? (float) $r['kilometraje'] : null,
                                    'tiempo_ruta'       => is_numeric($r['tiempoRuta'] ?? null) ? (int) $r['tiempoRuta'] : null,
                                    'valor_combustible' => is_numeric($r['valorCombustible'] ?? null) ? (float) $r['valorCombustible'] : null,
                                    'puesto_control'    => $nombrePc,
                                    'pc_kilometraje'    => (is_array($pc) && is_numeric($pc['kilometraje'] ?? null)) ? (float) $pc['kilometraje'] : null,
                                    'pc_latitud'        => $lat,
                                    'pc_longitud'       => $lng,
                                    'pc_tiempo'         => is_array($pc) ? ($pc['tiempo'] ?? null) : null,
                                    'peaje'             => $nombrePeaje,
                                    'updated_at'        => $ahora,
                                ];
                            }
                        }
                    }

                    if (!empty($filas)) {
                        foreach (array_chunk(array_values($filas), 500) as $lote) {
                            $columnasActualizar = array_diff(array_keys($lote[0]), ['codigo_ruta', 'puesto_control', 'peaje']);
                            DB::table('silogtran_api_rutas')->upsert($lote, ['codigo_ruta', 'puesto_control', 'peaje'], $columnasActualizar);
                            $total += count($lote);
                        }
                    }
                }

                $inicio->addDays(30);
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de rutas completada',
                'resultado' => [
                    'fecha_desde'   => $fechaMinima,
                    'fecha_hasta'   => $fin->format('Y-m-d'),
                    'procesados'    => $total,
                    'silogtran_msg' => $ultimoMsg,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
                'linea'   => $e->getLine(),
            ], 500);
        }
    }

    public function getRutasBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_rutas')
                ->orderBy('codigo_ruta')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'rutas.json', ['Content-Type' => 'application/json']);
    }

    public function syncRemitentes(Request $request)
    {
        set_time_limit(300);

        try {
            $fechaMinima = $request->query('fecha_desde')
                ?? $request->query('desde')
                ?? Carbon::today()->subDays(30)->format('Y-m-d');

            $inicio = Carbon::parse($fechaMinima);
            $fin    = $request->filled('fecha_hasta')
                ? Carbon::parse($request->query('fecha_hasta'))
                : ($request->filled('hasta') ? Carbon::parse($request->query('hasta')) : Carbon::today());

            $token     = $this->getSilogtranToken();
            $total     = 0;
            $ultimoMsg = null;
            $reintento = false;

            while ($inicio->lte($fin)) {
                $bloqueFin = $inicio->copy()->addDays(29)->min($fin);

                $response = Http::timeout(60)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarInformes", [
                    'modulo'        => '65',
                    'fecha_inicial' => $inicio->format('Y-m-d'),
                    'fecha_final'   => $bloqueFin->format('Y-m-d'),
                    'codigo'        => '',
                    'documento'     => '',
                    'limite'        => '300',
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) === false) {
                    return response()->json([
                        'status'     => 'error',
                        'mensaje'    => "Silogtran rechazó el bloque {$inicio->format('Y-m-d')} a {$bloqueFin->format('Y-m-d')}: {$ultimoMsg}",
                        'procesados' => $total,
                    ], 422);
                }

                $remitentes = $json['data']['remitentes'] ?? [];

                if (!empty($remitentes)) {
                    $filas = [];
                    $ahora = now();

                    foreach ($remitentes as $r) {
                        $codRemitente = trim((string) ($r['codigoRemitente'] ?? ''));
                        if ($codRemitente === '') {
                            continue;
                        }

                        $lat = is_numeric($r['latitud'] ?? null) ? (float) $r['latitud'] : null;
                        $lng = is_numeric($r['longitud'] ?? null) ? (float) $r['longitud'] : null;

                        if ($lat !== null && ($lat < -90 || $lat > 90)) $lat = null;
                        if ($lng !== null && ($lng < -180 || $lng > 180)) $lng = null;

                        $filas[$codRemitente] = [
                            'codigo_remitente' => $codRemitente,
                            'tipo_documento'   => $r['tipoDocumento'] ?? null,
                            'documento'        => isset($r['documento']) ? trim((string) $r['documento']) : null,
                            'razon_social'     => $r['razonSocial'] ?? null,
                            'segundo_nombre'   => $r['segundoNombre'] ?? null,
                            'primer_apellido'  => $r['primerApellido'] ?? null,
                            'segundo_apellido' => $r['segundoApellido'] ?? null,
                            'direccion'        => $r['direccion'] ?? null,
                            'telefono'         => $r['telefono'] ?? null,
                            'email'            => $r['email'] ?? null,
                            'estado'           => $r['estado'] ?? null,
                            'latitud'          => $lat,
                            'longitud'         => $lng,
                            'updated_at'       => $ahora,
                        ];
                    }

                    if (!empty($filas)) {
                        foreach (array_chunk(array_values($filas), 500) as $lote) {
                            $columnasActualizar = array_diff(array_keys($lote[0]), ['codigo_remitente']);
                            DB::table('silogtran_api_remitentes')->upsert($lote, ['codigo_remitente'], $columnasActualizar);
                            $total += count($lote);
                        }
                    }
                }

                $inicio->addDays(30);
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de remitentes completada',
                'resultado' => [
                    'fecha_desde'   => $fechaMinima,
                    'fecha_hasta'   => $fin->format('Y-m-d'),
                    'procesados'    => $total,
                    'silogtran_msg' => $ultimoMsg,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
                'linea'   => $e->getLine(),
            ], 500);
        }
    }

    public function getRemitentesBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_remitentes')
                ->orderBy('codigo_remitente')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'remitentes.json', ['Content-Type' => 'application/json']);
    }

    public function syncDocumentosVehiculos(Request $request)
    {
        set_time_limit(300);

        try {
            $queryPlacas = DB::table('silogtran_api_manifiestos')
                ->whereNotNull('placa')
                ->where('placa', '!=', '')
                ->selectRaw('UPPER(TRIM(placa)) as placa')
                ->distinct()
                ->orderBy('placa');

            if ($request->filled('placa')) {
                $queryPlacas->whereRaw('UPPER(TRIM(placa)) = ?', [strtoupper(trim((string) $request->query('placa')))]);
            } elseif ($request->filled('dias')) {
                $queryPlacas->where('fecha', '>=', Carbon::today()->subDays((int) $request->query('dias'))->format('Y-m-d'));
            }

            if ($request->filled('offset')) {
                $queryPlacas->offset((int) $request->query('offset'));
            }
            if ($request->filled('limit')) {
                $queryPlacas->limit((int) $request->query('limit'));
            }

            $placas    = $queryPlacas->pluck('placa')->all();
            $token     = $this->getSilogtranToken();
            $totalDocs = 0;
            $reintento = false;
            $ahora     = now();

            for ($i = 0; $i < count($placas); $i++) {
                $placa = $placas[$i];

                $response = Http::timeout(30)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarAdjuntos", [
                    'modulo' => '20',
                    'codigo' => '',
                    'placa'  => $placa,
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    $i--;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) !== true) {
                    continue;
                }

                $docs        = $json['data']['documentos'] ?? [];
                $filas       = [];
                $urlsActivas = [];

                if (is_array($docs)) {
                    foreach ($docs as $doc) {
                        $url = trim((string) ($doc['url'] ?? ''));
                        if ($url === '') {
                            continue;
                        }

                        $vigencia = null;
                        $vigRaw   = trim((string) ($doc['vigencia'] ?? ''));
                        if ($vigRaw !== '' && $vigRaw !== '0000-00-00') {
                            try {
                                $vigencia = Carbon::parse($vigRaw)->toDateString();
                            } catch (\Throwable $e) {
                                $vigencia = null;
                            }
                        }

                        $urlsActivas[] = $url;
                        $filas[$url]   = [
                            'placa'          => $placa,
                            'tipo_documento' => $doc['tipoDocumento'] ?? null,
                            'url'            => $url,
                            'vigencia'       => $vigencia,
                            'updated_at'     => $ahora,
                        ];
                    }
                }

                if (!empty($filas)) {
                    DB::table('silogtran_api_documentos_vehiculos')->upsert(
                        array_values($filas),
                        ['placa', 'url'],
                        ['tipo_documento', 'vigencia', 'updated_at']
                    );
                    DB::table('silogtran_api_documentos_vehiculos')
                        ->where('placa', $placa)
                        ->whereNotIn('url', $urlsActivas)
                        ->delete();

                    $totalDocs += count($filas);
                } else {
                    DB::table('silogtran_api_documentos_vehiculos')
                        ->where('placa', $placa)
                        ->delete();
                }
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de documentos de vehículos completada',
                'resultado' => [
                    'placas_consultadas' => count($placas),
                    'documentos'         => $totalDocs,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
                'linea'   => $e->getLine(),
            ], 500);
        }
    }

    public function getDocumentosVehiculosBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_documentos_vehiculos')
                ->orderBy('placa')
                ->orderBy('tipo_documento')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'documentos_vehiculos.json', ['Content-Type' => 'application/json']);
    }

    public function syncDocumentosTrailers(Request $request)
    {
        set_time_limit(300);

        try {
            $queryTrailers = DB::table('silogtran_api_manifiestos')
                ->whereNotNull('trailer')
                ->where('trailer', '!=', '')
                ->selectRaw('UPPER(TRIM(trailer)) as trailer')
                ->distinct()
                ->orderBy('trailer');

            if ($request->filled('trailer')) {
                $queryTrailers->whereRaw('UPPER(TRIM(trailer)) = ?', [strtoupper(trim((string) $request->query('trailer')))]);
            } elseif ($request->filled('dias')) {
                $queryTrailers->where('fecha', '>=', Carbon::today()->subDays((int) $request->query('dias'))->format('Y-m-d'));
            }

            if ($request->filled('offset')) {
                $queryTrailers->offset((int) $request->query('offset'));
            }
            if ($request->filled('limit')) {
                $queryTrailers->limit((int) $request->query('limit'));
            }

            $trailers  = $queryTrailers->pluck('trailer')->all();
            $token     = $this->getSilogtranToken();
            $totalDocs = 0;
            $reintento = false;
            $ahora     = now();

            for ($i = 0; $i < count($trailers); $i++) {
                $trailer = $trailers[$i];

                $response = Http::timeout(30)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarAdjuntos", [
                    'modulo' => '58',
                    'codigo' => '',
                    'placa'  => $trailer,
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    $i--;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) !== true) {
                    continue;
                }

                $docs        = $json['data']['documentos'] ?? [];
                $filas       = [];
                $urlsActivas = [];

                if (is_array($docs)) {
                    foreach ($docs as $doc) {
                        $url = trim((string) ($doc['url'] ?? ''));
                        if ($url === '') {
                            continue;
                        }

                        $vigencia = null;
                        $vigRaw   = trim((string) ($doc['vigencia'] ?? ''));
                        if ($vigRaw !== '' && $vigRaw !== '0000-00-00') {
                            try {
                                $vigencia = Carbon::parse($vigRaw)->toDateString();
                            } catch (\Throwable $e) {
                                $vigencia = null;
                            }
                        }

                        $urlsActivas[] = $url;
                        $filas[$url]   = [
                            'trailer'        => $trailer,
                            'tipo_documento' => $doc['tipoDocumento'] ?? null,
                            'url'            => $url,
                            'vigencia'       => $vigencia,
                            'updated_at'     => $ahora,
                        ];
                    }
                }

                if (!empty($filas)) {
                    DB::table('silogtran_api_documentos_trailers')->upsert(
                        array_values($filas),
                        ['trailer', 'url'],
                        ['tipo_documento', 'vigencia', 'updated_at']
                    );
                    DB::table('silogtran_api_documentos_trailers')
                        ->where('trailer', $trailer)
                        ->whereNotIn('url', $urlsActivas)
                        ->delete();

                    $totalDocs += count($filas);
                } else {
                    DB::table('silogtran_api_documentos_trailers')
                        ->where('trailer', $trailer)
                        ->delete();
                }
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de documentos de tráilers completada',
                'resultado' => [
                    'trailers_consultados' => count($trailers),
                    'documentos'           => $totalDocs,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
                'linea'   => $e->getLine(),
            ], 500);
        }
    }

    public function getDocumentosTrailersBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_documentos_trailers')
                ->orderBy('trailer')
                ->orderBy('tipo_documento')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'documentos_trailers.json', ['Content-Type' => 'application/json']);
    }

    public function syncDocumentosPoseedores(Request $request)
    {
        set_time_limit(300);

        try {
            $queryPoseedores = DB::table('silogtran_api_manifiestos')
                ->whereNotNull('id_poseedor')
                ->where('id_poseedor', '!=', '')
                ->selectRaw('TRIM(id_poseedor) as id_poseedor, MAX(NULLIF(TRIM(poseedor), "")) as poseedor')
                ->groupByRaw('TRIM(id_poseedor)')
                ->orderBy('id_poseedor');

            if ($request->filled('documento')) {
                $queryPoseedores->whereRaw('TRIM(id_poseedor) = ?', [trim((string) $request->query('documento'))]);
            } elseif ($request->filled('dias')) {
                $queryPoseedores->where('fecha', '>=', Carbon::today()->subDays((int) $request->query('dias'))->format('Y-m-d'));
            }

            if ($request->filled('offset')) {
                $queryPoseedores->offset((int) $request->query('offset'));
            }
            if ($request->filled('limit')) {
                $queryPoseedores->limit((int) $request->query('limit'));
            }

            $poseedores = $queryPoseedores->get()->values();
            $token      = $this->getSilogtranToken();
            $totalDocs  = 0;
            $reintento  = false;
            $ahora      = now();

            for ($i = 0; $i < $poseedores->count(); $i++) {
                $item       = $poseedores[$i];
                $idPoseedor = $item->id_poseedor;
                $poseedor   = $item->poseedor;

                $response = Http::timeout(30)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarAdjuntos", [
                    'modulo'    => '18',
                    'codigo'    => '',
                    'documento' => $idPoseedor,
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    $i--;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) !== true) {
                    continue;
                }

                $docs        = $json['data']['documentos'] ?? [];
                $filas       = [];
                $urlsActivas = [];

                if (is_array($docs)) {
                    foreach ($docs as $doc) {
                        $url = trim((string) ($doc['url'] ?? ''));
                        if ($url === '') {
                            continue;
                        }

                        $vigencia = null;
                        $vigRaw   = trim((string) ($doc['vigencia'] ?? ''));
                        if ($vigRaw !== '' && $vigRaw !== '0000-00-00') {
                            try {
                                $vigencia = Carbon::parse($vigRaw)->toDateString();
                            } catch (\Throwable $e) {
                                $vigencia = null;
                            }
                        }

                        $urlsActivas[] = $url;
                        $filas[$url]   = [
                            'id_poseedor'    => $idPoseedor,
                            'poseedor'       => $poseedor,
                            'tipo_documento' => $doc['tipoDocumento'] ?? null,
                            'url'            => $url,
                            'vigencia'       => $vigencia,
                            'updated_at'     => $ahora,
                        ];
                    }
                }

                if (!empty($filas)) {
                    DB::table('silogtran_api_documentos_poseedores')->upsert(
                        array_values($filas),
                        ['id_poseedor', 'url'],
                        ['poseedor', 'tipo_documento', 'vigencia', 'updated_at']
                    );
                    DB::table('silogtran_api_documentos_poseedores')
                        ->where('id_poseedor', $idPoseedor)
                        ->whereNotIn('url', $urlsActivas)
                        ->delete();

                    $totalDocs += count($filas);
                } else {
                    DB::table('silogtran_api_documentos_poseedores')
                        ->where('id_poseedor', $idPoseedor)
                        ->delete();
                }
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de documentos de poseedores completada',
                'resultado' => [
                    'poseedores_consultados' => $poseedores->count(),
                    'documentos'             => $totalDocs,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
                'linea'   => $e->getLine(),
            ], 500);
        }
    }

    public function getDocumentosPoseedoresBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_documentos_poseedores')
                ->orderBy('poseedor')
                ->orderBy('tipo_documento')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'documentos_poseedores.json', ['Content-Type' => 'application/json']);
    }

    public function syncDocumentosConductores(Request $request)
    {
        set_time_limit(300);

        try {
            $queryConductores = DB::table('silogtran_api_manifiestos')
                ->whereNotNull('id_conductor')
                ->where('id_conductor', '!=', '')
                ->selectRaw('TRIM(id_conductor) as id_conductor, MAX(NULLIF(TRIM(conductor), "")) as conductor')
                ->groupByRaw('TRIM(id_conductor)')
                ->orderBy('id_conductor');

            if ($request->filled('documento')) {
                $queryConductores->whereRaw('TRIM(id_conductor) = ?', [trim((string) $request->query('documento'))]);
            } elseif ($request->filled('dias')) {
                $queryConductores->where('fecha', '>=', Carbon::today()->subDays((int) $request->query('dias'))->format('Y-m-d'));
            }

            if ($request->filled('offset')) {
                $queryConductores->offset((int) $request->query('offset'));
            }
            if ($request->filled('limit')) {
                $queryConductores->limit((int) $request->query('limit'));
            }

            $conductores = $queryConductores->get()->values();
            $token       = $this->getSilogtranToken();
            $totalDocs   = 0;
            $reintento   = false;
            $ahora       = now();

            for ($i = 0; $i < $conductores->count(); $i++) {
                $item        = $conductores[$i];
                $idConductor = $item->id_conductor;
                $conductor   = $item->conductor;

                $response = Http::timeout(30)->withHeaders([
                    'Authorization' => $token,
                    'Accept'        => 'application/json',
                ])->post("{$this->baseUrl}?api=Servicio.ApiPlexa.consultarAdjuntos", [
                    'modulo'    => '18',
                    'codigo'    => '',
                    'documento' => $idConductor,
                ]);

                $json      = $response->json() ?? [];
                $ultimoMsg = $json['msg'] ?? ('HTTP ' . $response->status());

                if (($response->status() === 401 || (($json['success'] ?? true) === false && str_contains(strtolower($ultimoMsg), 'token'))) && !$reintento) {
                    Cache::forget('silogtran_api_token');
                    $token     = $this->getSilogtranToken();
                    $reintento = true;
                    $i--;
                    continue;
                }

                $reintento = false;

                if (($json['success'] ?? false) !== true) {
                    continue;
                }

                $docs        = $json['data']['documentos'] ?? [];
                $filas       = [];
                $urlsActivas = [];

                if (is_array($docs)) {
                    foreach ($docs as $doc) {
                        $url = trim((string) ($doc['url'] ?? ''));
                        if ($url === '') {
                            continue;
                        }

                        $vigencia = null;
                        $vigRaw   = trim((string) ($doc['vigencia'] ?? ''));
                        if ($vigRaw !== '' && $vigRaw !== '0000-00-00') {
                            try {
                                $vigencia = Carbon::parse($vigRaw)->toDateString();
                            } catch (\Throwable $e) {
                                $vigencia = null;
                            }
                        }

                        $urlsActivas[] = $url;
                        $filas[$url]   = [
                            'id_conductor'   => $idConductor,
                            'conductor'      => $conductor,
                            'tipo_documento' => $doc['tipoDocumento'] ?? null,
                            'url'            => $url,
                            'vigencia'       => $vigencia,
                            'updated_at'     => $ahora,
                        ];
                    }
                }

                if (!empty($filas)) {
                    DB::table('silogtran_api_documentos_conductores')->upsert(
                        array_values($filas),
                        ['id_conductor', 'url'],
                        ['conductor', 'tipo_documento', 'vigencia', 'updated_at']
                    );
                    DB::table('silogtran_api_documentos_conductores')
                        ->where('id_conductor', $idConductor)
                        ->whereNotIn('url', $urlsActivas)
                        ->delete();

                    $totalDocs += count($filas);
                } else {
                    DB::table('silogtran_api_documentos_conductores')
                        ->where('id_conductor', $idConductor)
                        ->delete();
                }
            }

            return response()->json([
                'status'    => 'ok',
                'mensaje'   => 'Sincronización de documentos de conductores completada',
                'resultado' => [
                    'conductores_consultados' => $conductores->count(),
                    'documentos'              => $totalDocs,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'mensaje' => $e->getMessage(),
                'linea'   => $e->getLine(),
            ], 500);
        }
    }

    public function getDocumentosConductoresBI()
    {
        return response()->streamDownload(function () {
            echo '[';
            $first = true;
            DB::table('silogtran_api_documentos_conductores')
                ->orderBy('conductor')
                ->orderBy('tipo_documento')
                ->cursor()
                ->each(function ($row) use (&$first) {
                    if (!$first) echo ',';
                    unset($row->id, $row->updated_at);
                    echo json_encode($row, JSON_UNESCAPED_UNICODE);
                    $first = false;
                });
            echo ']';
        }, 'documentos_conductores.json', ['Content-Type' => 'application/json']);
    }
}