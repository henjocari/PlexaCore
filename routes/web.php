<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Http\Request;
use App\Http\Controllers\ConductorController;
use App\Http\Controllers\CloudFleet_Conductores;
use App\Http\Controllers\HabitacionController;
use App\Http\Controllers\LoginController;
use App\Http\Middleware\VerificarModulo;
use App\Http\Middleware\RefreshPermissions;
use App\Http\Controllers\HistorialHabitacionController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\PrecioGlpController;
use App\Http\Controllers\CarruselController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TratamientoDatosController;
use App\Http\Controllers\InspeccionQuimicaController;
use App\Http\Controllers\ManifiestosController;
use App\Http\Controllers\PlanDeProcedimientoController;
use App\Http\Controllers\ViajesTransportadosController;
use App\Http\Controllers\QanalyticsController;
use App\Http\Controllers\SilogtranPqrsController;
use App\Http\Controllers\SilogtranCotizacionController;
use App\Http\Controllers\Api\SilogtranSyncController;


// ----------------------
// RUTAS PÚBLICAS (sin login)
// ----------------------
Route::get('/login', [LoginController::class, 'showLogin'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.post');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Entrada de clientes desde Silogtran: el NIT llega por POST y no aparece en la URL.
Route::post('/silogtran/pqrs/portal', [SilogtranPqrsController::class, 'portal'])
    ->middleware('throttle:60,1')
    ->name('silogtran.pqrs.portal');

Route::post('/cotizaciones/portal', [SilogtranCotizacionController::class, 'portal'])
    ->middleware('throttle:60,1')
    ->name('silogtran.cotizaciones.portal');

// PQRS embebido en Silogtran (iframe): sin login. Ver app/Support/AccesoEmbed.php
Route::get('/silogtran/pqrs/embed', [SilogtranPqrsController::class, 'embed'])
    ->name('silogtran.pqrs.embed');

Route::post('/silogtran/pqrs/embed', [SilogtranPqrsController::class, 'embedStore'])
    ->middleware('throttle:10,1')   // máx. 10 radicaciones por minuto por IP
    ->name('silogtran.pqrs.embed.store');

// Cotización de tarifas embebida en el portal de clientes (iframe): misma regla que la PQRS.
Route::get('/cotizaciones/embed', [SilogtranCotizacionController::class, 'embed'])
    ->name('silogtran.cotizaciones.embed');

Route::post('/cotizaciones/embed', [SilogtranCotizacionController::class, 'embedStore'])
    ->middleware('throttle:10,1')
    ->name('silogtran.cotizaciones.embed.store');

// Mis solicitudes (clientes, sin login): el cliente recibe en su correo un enlace
// firmado con el que ve solo sus PQRS y cotizaciones.
Route::get('/mis-solicitudes', [\App\Http\Controllers\MisSolicitudesController::class, 'form'])
    ->name('mis-solicitudes');

Route::post('/mis-solicitudes', [\App\Http\Controllers\MisSolicitudesController::class, 'enviar'])
    ->middleware('throttle:5,1')
    ->name('mis-solicitudes.enviar');

Route::get('/mis-solicitudes/ver', [\App\Http\Controllers\MisSolicitudesController::class, 'ver'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('mis-solicitudes.ver');

// Seguimiento de una PQRS desde el correo del cliente (enlace firmado, sin login).
// Si alguien cambia el radicado en la URL, la firma deja de ser válida (403).
Route::get('/pqrs/seguimiento/{radicado}', [SilogtranPqrsController::class, 'seguimiento'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('pqrs.seguimiento');

// ----------------------
// RUTAS PROTEGIDAS (requieren sesión)
// ----------------------
Route::middleware(['auth', RefreshPermissions::class])->group(function () {

    Route::get('/', function () { return view('index'); })->name('index');
    Route::get('/index', function () { return view('index'); });

    // 🚫 Módulo Dashboard
    Route::get('/dashboard', function () { return view('dashboard'); })
        ->middleware(VerificarModulo::class . ':Dashboard')
        ->name('dashboard');

    // 🚫 Módulo Tabla Conductores
    Route::get('/tablas', [ConductorController::class, 'tablas'])
        ->middleware(VerificarModulo::class . ':Tabla Conductores')
        ->name('tablas');

    // 🚫 Módulo Hotel
    Route::get('/hotel', [HabitacionController::class, 'hotel'])
        ->middleware(VerificarModulo::class . ':Hotel')
        ->name('hotel');

    //--------------Usuarios------------\\
    Route::get('/usuarios', [UsuarioController::class, 'index'])
        ->middleware(VerificarModulo::class . ':Usuarios')
        ->name('usuarios');

    Route::post('/usuarios', [UsuarioController::class, 'store'])
        ->middleware(VerificarModulo::class . ':Usuarios')
        ->name('usuarios.store');

    Route::put('/usuarios/{cedula}', [UsuarioController::class, 'update'])
        ->middleware(VerificarModulo::class . ':Usuarios')
        ->name('usuarios.update');

    Route::post('/usuarios/{cedula}/toggle', [UsuarioController::class, 'toggle'])
        ->middleware(VerificarModulo::class . ':Usuarios')
        ->name('usuarios.toggle');

    // 🆕 Roles (crear / actualizar / eliminar)
    Route::post('/usuarios/roles', [UsuarioController::class, 'storeRol'])
        ->middleware(VerificarModulo::class . ':Usuarios')
        ->name('usuarios.roles.store');

    Route::put('/usuarios/roles/{id}', [UsuarioController::class, 'updateRol'])
        ->middleware(VerificarModulo::class . ':Usuarios')
        ->name('usuarios.roles.update');

    Route::delete('/usuarios/roles/{id}', [UsuarioController::class, 'destroyRol'])
        ->middleware(VerificarModulo::class . ':Usuarios')
        ->name('usuarios.roles.destroy');

    //--------------Precio GLP------------\\
    Route::get('/precio-glp', [PrecioGlpController::class, 'precioglp'])
        ->middleware(VerificarModulo::class . ':Precio GLP')
        ->name('precio.glp');

    Route::post('/precio-glp/store', [PrecioGlpController::class, 'store'])
        ->middleware(VerificarModulo::class . ':Precio GLP')
        ->name('precio.store');

    Route::patch('/precio-glp/{id}/inactivar', [PrecioGlpController::class, 'inactivar'])
        ->middleware(VerificarModulo::class . ':Precio GLP')
        ->name('precio.inactivar');

    // ==========================================
    //           MÓDULO DE VIAJES
    // ==========================================
    Route::get('/solicitar-viaje', [TicketController::class, 'verSolicitar'])
        ->middleware(VerificarModulo::class . ':Solicitar Viaje')
        ->name('tickets.solicitar');

    Route::get('/gestion-viajes', [TicketController::class, 'verGestion'])
        ->middleware(VerificarModulo::class . ':Gestion Viajes')
        ->name('tickets.gestion');

    Route::post('/tickets/crear', [TicketController::class, 'store'])->name('tickets.store');
    Route::post('/tickets/{id}/gestionar', [TicketController::class, 'gestionar'])->name('tickets.gestionar');

    //--------------CARRUSEL------------\\
    Route::get('/carrusel', [CarruselController::class, 'carrusel'])
        ->middleware(VerificarModulo::class . ':Carrusel')
        ->name('carrusel.index');

    Route::post('/carrusel/guardar', [CarruselController::class, 'store'])
        ->middleware(VerificarModulo::class . ':Carrusel')
        ->name('carrusel.store');

    Route::post('/carrusel/{id}/update-imagen', [CarruselController::class, 'updateImagen'])
        ->middleware(VerificarModulo::class . ':Carrusel')
        ->name('carrusel.update_imagen');

    Route::patch('/carrusel/{id}/inactivar', [CarruselController::class, 'inactivar'])
        ->middleware(VerificarModulo::class . ':Carrusel')
        ->name('carrusel.inactivar');

    Route::patch('/carrusel/{id}/activar', [CarruselController::class, 'activar'])
        ->middleware(VerificarModulo::class . ':Carrusel')
        ->name('carrusel.activar');

    // ==========================================
    //  MÓDULO INSPECCIONES QUÍMICAS  (antes amarrado a Hotel)
    // ==========================================
    Route::get('/inspeccion-quimica', [InspeccionQuimicaController::class, 'create'])
        ->middleware(VerificarModulo::class . ':Inspecciones Quimicas')
        ->name('inspeccion.quimica');

    Route::post('/inspeccion-quimica', [InspeccionQuimicaController::class, 'store'])
        ->middleware(VerificarModulo::class . ':Inspecciones Quimicas')
        ->name('inspecciones.store');

    Route::get('/inspeccion-quimica/historico', [InspeccionQuimicaController::class, 'index'])
        ->middleware(VerificarModulo::class . ':Inspecciones Quimicas')
        ->name('inspecciones.index');

    // ==========================================
    //  MÓDULO PLAN DE PROCEDIMIENTO  (antes amarrado a Hotel)
    // ==========================================
    Route::get('/plan-de-procedimiento', [PlanDeProcedimientoController::class, 'index'])
        ->middleware(VerificarModulo::class . ':Plan de Procedimiento')
        ->name('plandeprocedimiento.index');

    Route::get('/plan-de-procedimiento/datos', [PlanDeProcedimientoController::class, 'datos'])
        ->middleware(VerificarModulo::class . ':Plan de Procedimiento')
        ->name('plandeprocedimiento.datos');

    Route::post('/plan-de-procedimiento/guardar', [PlanDeProcedimientoController::class, 'guardar'])
        ->middleware(VerificarModulo::class . ':Plan de Procedimiento')
        ->name('plandeprocedimiento.guardar');

    Route::get('/plan-de-procedimiento/pdf', [PlanDeProcedimientoController::class, 'exportarPdf'])
        ->middleware(VerificarModulo::class . ':Plan de Procedimiento')
        ->name('plandeprocedimiento.pdf');

    // ==========================================
    //  MÓDULO MANIFIESTOS  (antes amarrado a Hotel)
    // ==========================================
    Route::get('/manifiestos', [ManifiestosController::class, 'index'])
        ->middleware(VerificarModulo::class . ':Manifiestos')
        ->name('manifiestos');

    // Recibo PDF (sin candado: se abre desde el modal de manifiestos)
    Route::get('/manifiestos/recibo/{id}', [ManifiestosController::class, 'recibo'])
        ->name('manifiestos.recibo');

    // ==========================================
    //  MÓDULO TRATAMIENTO DE DATOS  (antes sin candado)
    // ==========================================
    Route::get('/tratamientodedatos', [TratamientoDatosController::class, 'index'])
        ->middleware(VerificarModulo::class . ':Tratamiento Datos')
        ->name('tratamientodedatos.index');

    Route::post('/tratamientodedatos/actualizar', [TratamientoDatosController::class, 'update'])
        ->middleware(VerificarModulo::class . ':Tratamiento Datos')
        ->name('tratamientodedatos.update');

    // ==========================================
    //        RUTAS DE TICKETS (PAPELERA)
    // ==========================================
    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('/tickets/papelera', [TicketController::class, 'papelera'])->name('tickets.papelera');
    Route::patch('/tickets/{id}/inactivar', [TicketController::class, 'inactivar'])->name('tickets.inactivar');
    Route::patch('/tickets/{id}/activar', [TicketController::class, 'activar'])->name('tickets.activar');

    Route::get('/gestiondehotel', function () { return view('gestiondehotel'); });
    Route::get('/utilidades', function () { return view('buttons'); });

    Route::get('/probar-email', function() {
        try {
            $miCorreo = 'roisroisomg@gmail.com';
            $datos = [
                'empleado' => 'Usuario de Prueba',
                'destino' => 'Destino Test',
                'fecha' => '2026-12-31'
            ];
            Illuminate\Support\Facades\Mail::to($miCorreo)
                ->send(new App\Mail\SolicitudViajeMail($datos));
            return "✅ ¡ÉXITO! Laravel dice que envió el correo.";
        } catch (\Exception $e) {
            return "❌ ERROR DETECTADO: " . $e->getMessage();
        }
    });

    // Conductores CRUD
    Route::get('/conductores/{id}', [ConductorController::class, 'show']);
    Route::post('/conductores', [ConductorController::class, 'store']);
    Route::put('/conductores/{id}', [ConductorController::class, 'update']);
    Route::delete('/conductores/{id}', [ConductorController::class, 'destroy']);
    Route::get('/conductores/buscar', [ConductorController::class, 'buscarDisponibles'])
        ->name('conductores.buscar');

    // CloudFleet: botón "Actualizar" de la Tabla de Conductores (tablas.blade.php)
    Route::get('/cloud_conductor/', [CloudFleet_Conductores::class, 'obtenerTodos'])
        ->middleware(VerificarModulo::class . ':Tabla Conductores')
        ->name('actualizarconductores');

    // Habitaciones
    Route::put('/habitaciones/{numero}', [HabitacionController::class, 'update'])
        ->name('habitaciones.update');

    Route::post('/habitaciones/{id}/asignar', [HabitacionController::class, 'asignarConductor'])
        ->name('habitaciones.asignar');

    Route::post('/habitaciones/{id}/desasignar', [HabitacionController::class, 'desasignarConductor'])
        ->name('habitaciones.desasignar');

    // ==========================================
    //  MÓDULO SILOGTRAN - PQRS
    // ==========================================
    Route::get('/silogtran/pqrs', [SilogtranPqrsController::class, 'index'])
        ->middleware(VerificarModulo::class . ':PQRS')
        ->name('silogtran.pqrs');

    Route::post('/silogtran/pqrs', [SilogtranPqrsController::class, 'store'])
        ->middleware(VerificarModulo::class . ':PQRS')
        ->name('silogtran.pqrs.store');

    Route::post('/silogtran/pqrs/{id}/gestionar', [SilogtranPqrsController::class, 'gestionar'])
        ->middleware(VerificarModulo::class . ':PQRS')
        ->name('silogtran.pqrs.gestionar');

    // ==========================================
    //  MÓDULO SILOGTRAN - COTIZACIÓN DE TARIFAS
    // ==========================================
    Route::get('/cotizaciones', [SilogtranCotizacionController::class, 'index'])
        ->middleware(VerificarModulo::class . ':Cotizaciones')
        ->name('silogtran.cotizaciones');

    Route::post('/cotizaciones', [SilogtranCotizacionController::class, 'store'])
        ->middleware(VerificarModulo::class . ':Cotizaciones')
        ->name('silogtran.cotizaciones.store');

    Route::post('/cotizaciones/{id}/gestionar', [SilogtranCotizacionController::class, 'gestionar'])
        ->middleware(VerificarModulo::class . ':Cotizaciones')
        ->name('silogtran.cotizaciones.gestionar');

    // HISTORIAL DE HABITACIONES
    Route::get('/historial-habitaciones/export-excel', [HistorialHabitacionController::class, 'exportExcel'])
        ->middleware(VerificarModulo::class . ':Historial Habitacion')
        ->name('historial.export.excel');

    Route::get('/historial-habitaciones', [HistorialHabitacionController::class, 'index'])
        ->middleware(VerificarModulo::class . ':Historial Habitacion')
        ->name('historial.habitaciones');

});


    // ==========================================
    //     RUTAS PÚBLICAS DE LA API Y RECURSOS
    // ==========================================

    // Guardar firma desde PlexaWeb / Flask
    Route::post(
        '/guardar-firma',
        [\App\Http\Controllers\TratamientoDatosController::class, 'guardarFirmaApi']
    );

    // Ver documento firmado (stream en navegador)
    Route::get(
        '/tratamiento-datos/documento/{id}',
        [\App\Http\Controllers\TratamientoDatosController::class, 'verDocumento']
    )->name('firma.documento');

    // Descargar documento firmado como PDF
    Route::get(
        '/tratamiento-datos/documento/{id}/descargar',
        [\App\Http\Controllers\TratamientoDatosController::class, 'descargarDocumento']
    )->name('firma.descargar');

    // Obtener textos y colores de tratamiento de datos
    Route::get(
        '/obtener-textos',
        [\App\Http\Controllers\TratamientoDatosController::class, 'obtenerTextosApi']
    );

    // 👇 RUTA DEL PDF SACADA DEL CANDADO PARA QUE NEWPLEXA LA PUEDA LEER (VISOR)
    Route::get('/precio-glp/publico/{archivo}', [PrecioGlpController::class, 'verPDF'])
        ->name('precio.publico');

    // 👇 RUTA PARA FORZAR LA DESCARGA DEL PDF (BOTÓN AZUL)
    Route::get('/precio-glp/descargar/{archivo}', [PrecioGlpController::class, 'descargarPDF'])
        ->name('precio.descargar');

    // ==========================================
    //  MÓDULO INFORME GERENCIAL (SILOGTRAN)
    // ==========================================
    Route::match(['get', 'post'], '/viajes-transportados', [\App\Http\Controllers\ViajesTransportadosController::class, 'index'])
        ->middleware(VerificarModulo::class . ':Informe Gerencial')
        ->name('viajes.transportados');

    Route::post('/viajes-transportados/excel', [\App\Http\Controllers\ViajesTransportadosController::class, 'exportarExcel'])
            ->middleware(VerificarModulo::class . ':Informe Gerencial')
            ->name('viajes.excel');

    // RUTAS CORRECTAS PARA DESCARGA
    Route::get('/descargar-colaborador/{id}', [TratamientoDatosController::class, 'descargarColaborador']);
    Route::get('/descargar-tercero/{id}', [TratamientoDatosController::class, 'descargarTercero']);

    // ==========================================
    //  MÓDULO QANALYTICS (GPS y Logs)
    // ==========================================
    Route::get('/qanalytics', [\App\Http\Controllers\QanalyticsController::class, 'index'])
        ->middleware(VerificarModulo::class . ':QAnalytics')
        ->name('qanalytics');

    // Nuevas rutas para el CRUD de gps_filtros
    Route::post('/qanalytics/filtros', [\App\Http\Controllers\QanalyticsController::class, 'storeFiltro'])
        ->middleware(VerificarModulo::class . ':QAnalytics')
        ->name('qanalytics.filtros.store');

    Route::put('/qanalytics/filtros/{id}', [\App\Http\Controllers\QanalyticsController::class, 'updateFiltro'])
        ->middleware(VerificarModulo::class . ':QAnalytics')
        ->name('qanalytics.filtros.update');

    Route::delete('/qanalytics/filtros/{id}', [\App\Http\Controllers\QanalyticsController::class, 'destroyFiltro'])
        ->middleware(VerificarModulo::class . ':QAnalytics')
        ->name('qanalytics.filtros.destroy');
    
    // ==========================================
    //  TOKEN QANALYTICS
    // ==========================================

    Route::get('/cron/ejecutar', function (Request $request) {
        $tokenSecreto = 'PLEXA_CRON_2026_xyz'; 

        if ($request->query('token') !== $tokenSecreto) {
            return response()->json(['error' => 'Acceso denegado'], 401);
        }

        try {
            // Ejecuta la sincronización que internamente ya dispara el envío a QAnalytics
            Artisan::call('gps:sync');
            $salidaCombinada = Artisan::output();

            return response()->json([
                'status' => 'ok', 
                'mensaje' => 'Secuencia integrada completada',
                'resultado' => $salidaCombinada
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error', 
                'mensaje' => $e->getMessage()
            ], 500);
        }
    });

    Route::post('/qanalytics/temporales', [QanalyticsController::class, 'storeTemporal'])->name('qanalytics.temporales.store');
    Route::delete('/qanalytics/temporales/{id}', [QanalyticsController::class, 'destroyTemporal'])->name('qanalytics.temporales.destroy');
    Route::get('/qanalytics/logs/exportar', [App\Http\Controllers\QanalyticsController::class, 'exportarLogs'])->name('qanalytics.logs.exportar');

     // ==========================================
    //  API SILOGTRAN
    // ==========================================

    Route::get('/silogtran/sync/manifiestos', [SilogtranSyncController::class, 'syncManifiestos'])
        ->middleware('modulo.token:manifiestos');

    // Lectura desde Power BI (GET con ?token=...)
    Route::get('/bi/manifiestos', [SilogtranSyncController::class, 'getManifiestosBI'])
        ->middleware('modulo.token:bi_manifiestos');

    Route::get('/silogtran/sync/remesas', [SilogtranSyncController::class, 'syncRemesas'])
    ->middleware('modulo.token:remesas');

    Route::get('/bi/remesas', [SilogtranSyncController::class, 'getRemesasBI'])
        ->middleware('modulo.token:bi_remesas');

    Route::get('/silogtran/sync/liquidaciones', [SilogtranSyncController::class, 'syncLiquidaciones'])
        ->middleware('modulo.token:liquidaciones');

    Route::get('/bi/liquidaciones', [SilogtranSyncController::class, 'getLiquidacionesBI'])
        ->middleware('modulo.token:bi_liquidaciones');

    Route::get('/silogtran/sync/tarifas', [SilogtranSyncController::class, 'syncTarifas'])
        ->middleware('modulo.token:tarifas');

    Route::get('/bi/tarifas', [SilogtranSyncController::class, 'getTarifasBI'])
        ->middleware('modulo.token:bi_tarifas');

    Route::get('/silogtran/sync/fletes', [SilogtranSyncController::class, 'syncFletes'])
        ->middleware('modulo.token:fletes');

    Route::get('/bi/fletes', [SilogtranSyncController::class, 'getFletesBI'])
        ->middleware('modulo.token:bi_fletes');

    Route::get('/silogtran/sync/rutas', [SilogtranSyncController::class, 'syncRutas'])
        ->middleware('modulo.token:rutas');

    Route::get('/bi/rutas', [SilogtranSyncController::class, 'getRutasBI'])
        ->middleware('modulo.token:bi_rutas');

    Route::get('/silogtran/sync/remitentes', [SilogtranSyncController::class, 'syncRemitentes'])
        ->middleware('modulo.token:remitentes');

    Route::get('/bi/remitentes', [SilogtranSyncController::class, 'getRemitentesBI'])
        ->middleware('modulo.token:bi_remitentes');
    
    Route::get('/silogtran/sync/documentos-vehiculos', [SilogtranSyncController::class, 'syncDocumentosVehiculos'])
        ->middleware('modulo.token:doc_vehiculos');

    Route::get('/bi/documentos-vehiculos', [SilogtranSyncController::class, 'getDocumentosVehiculosBI'])
        ->middleware('modulo.token:bi_doc_vehiculos');

    Route::get('/silogtran/sync/documentos-trailers', [SilogtranSyncController::class, 'syncDocumentosTrailers'])
        ->middleware('modulo.token:doc_trailers');
                                                                                                                                                               
    Route::get('/bi/documentos-trailers', [SilogtranSyncController::class, 'getDocumentosTrailersBI'])
        ->middleware('modulo.token:bi_doc_trailers');

    Route::get('/silogtran/sync/documentos-poseedores', [SilogtranSyncController::class, 'syncDocumentosPoseedores'])
        ->middleware('modulo.token:doc_poseedores');

    Route::get('/bi/documentos-poseedores', [SilogtranSyncController::class, 'getDocumentosPoseedoresBI'])
        ->middleware('modulo.token:bi_doc_poseedores');

    Route::get('/silogtran/sync/documentos-conductores', [SilogtranSyncController::class, 'syncDocumentosConductores'])
        ->middleware('modulo.token:doc_conductores');

    Route::get('/bi/documentos-conductores', [SilogtranSyncController::class, 'getDocumentosConductoresBI'])
        ->middleware('modulo.token:bi_doc_conductores');