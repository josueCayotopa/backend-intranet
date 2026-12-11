<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmpresaController;
use App\Http\Controllers\Api\EquipoController;
use App\Http\Controllers\Api\PermisoController;
use App\Http\Controllers\Api\ErpController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\CheckSessionActivity;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Intranet CLL
|--------------------------------------------------------------------------
| Prefijo global: /api/v1 (configurado en bootstrap/app.php)
|--------------------------------------------------------------------------
*/

// ── Rutas públicas ──────────────────────────────────────────────────────
Route::post('/auth/login',              [AuthController::class, 'login']);
Route::post('/auth/recuperar-password', [AuthController::class, 'recuperarPassword']);
Route::get('/empresas',                 [EmpresaController::class, 'index']);

// ── Rutas protegidas con Sanctum + control de inactividad ───────────────
Route::middleware(['auth:sanctum', CheckSessionActivity::class])->group(function () {

    // Auth
    Route::prefix('auth')->group(function () {
        Route::post('/logout',              [AuthController::class, 'logout']);
        Route::post('/logout-todos',        [AuthController::class, 'logoutTodos']);
        Route::get('/me',                   [AuthController::class, 'me']);
        Route::post('/ping',                [AuthController::class, 'ping']);
        Route::post('/cambiar-password',    [AuthController::class, 'cambiarPassword']);
        Route::post('/foto',                [AuthController::class, 'subirFoto']);
        Route::post('/firma',               [AuthController::class, 'subirFirma']);
        Route::get('/sesiones',             [AuthController::class, 'sesiones']);
        Route::delete('/sesiones/{id}',     [AuthController::class, 'cerrarSesion']);
    });

    // Empresas (administración) — solo ADMIN
    Route::middleware(EnsureAdmin::class)->prefix('empresas')->group(function () {
        Route::post('/',                         [EmpresaController::class, 'store']);
        Route::put('/{id}',                      [EmpresaController::class, 'update']);
        Route::patch('/{id}/toggle-activo',      [EmpresaController::class, 'toggleActivo']);
        Route::get('/{id}/probar-conexion',      [EmpresaController::class, 'probarConexion']);
        Route::post('/{id}/logo',                [EmpresaController::class, 'subirLogo']);
    });

    // Usuarios de la intranet — solo ADMIN
    Route::middleware(EnsureAdmin::class)->prefix('usuarios')->group(function () {
        Route::get('/',                              [UserController::class, 'index']);
        Route::post('/',                             [UserController::class, 'store']);
        Route::put('/{id}',                          [UserController::class, 'update']);
        Route::patch('/{id}/toggle-activo',          [UserController::class, 'toggleActivo']);
        Route::patch('/{id}/cambiar-password',       [UserController::class, 'cambiarPassword']);
    });

    // ERP — datos del trabajador autenticado
    Route::prefix('erp')->group(function () {
        Route::get('/dashboard',   [ErpController::class, 'dashboard']);
        Route::get('/trabajador',  [ErpController::class, 'trabajador']);
        Route::get('/periodos',    [ErpController::class, 'periodos']);
        Route::get('/boleta',      [ErpController::class, 'boleta']);      // ?periodo=202501
        Route::get('/horarios',    [ErpController::class, 'horarios']);    // ?mes=202501

        // Vacaciones procesadas — lectura de PLA_VACACIONES_MES_CAB (registradas por RRHH)
        Route::get('/vacaciones',                               [ErpController::class, 'vacaciones']);
        Route::get('/vacaciones-consolidado',                   [ErpController::class, 'vacacionesConsolidado']);
        Route::patch('/vacaciones/{codCorrVac}/aprobar',        [ErpController::class, 'aprobarVac']);
        Route::patch('/vacaciones/{codCorrVac}/cancelar',       [ErpController::class, 'cancelarVac']);

        // Solicitudes intranet — lectura/escritura en PLA_SOL_VACACIONES
        Route::get('/solicitudes-vac',                          [ErpController::class, 'solicitudesVac']);
        Route::post('/solicitudes-vac',                         [ErpController::class, 'crearSolicitudVac']);
        Route::patch('/solicitudes-vac/{codCorrSol}/cancelar',  [ErpController::class, 'cancelarSolVac']);

        // Configuración de vacaciones del trabajador (habilitado + límite anual)
        Route::get('/config-vac',                               [ErpController::class, 'configVac']);

        // Registro de visualización de boletas (1 registro por boleta/mes)
        Route::get('/boletas-vistas',                           [ErpController::class, 'boletasVistas']);
        Route::post('/boletas-vistas',                          [ErpController::class, 'registrarVisBoleta']);
        Route::post('/boletas-vistas/conformidad',              [ErpController::class, 'confirmarBoleta']);
        Route::post('/boletas-vistas/observacion',              [ErpController::class, 'observarBoleta']);
        Route::get('/boletas-pendientes',                       [ErpController::class, 'boletasPendientes']);
    });

    // Evaluar a mi personal — el jefe califica su sección (SP_RRHH_JEFE_* del hub)
    Route::prefix('equipo')->group(function () {
        Route::get('/resumen',                                            [EquipoController::class, 'resumen']);
        Route::get('/evaluaciones',                                       [EquipoController::class, 'index']);
        Route::get('/evaluaciones/{empresa}/{codPersonal}',               [EquipoController::class, 'show']);
        Route::put('/evaluaciones/{empresa}/{codPersonal}/{periodo}',     [EquipoController::class, 'guardar']);

        // Aprobar evaluaciones — el aprobador asignado (users.usuario = login) decide
        Route::get('/aprobaciones',                                       [EquipoController::class, 'aprobaciones']);
        Route::get('/aprobaciones/{empresa}/{codPersonal}/{periodo}',     [EquipoController::class, 'aprobacion']);
        Route::post('/aprobaciones/{empresa}/{aprobacionId}',             [EquipoController::class, 'resolverAprobacion'])
            ->whereNumber('aprobacionId');

        // Aprobar vacaciones — el jefe aprueba/rechaza las solicitudes de su personal (SP_RRHH_JEFE_SOL_VAC_*)
        Route::get('/vacaciones',                                         [EquipoController::class, 'vacaciones']);
        Route::post('/vacaciones/{empresa}/{codPersonal}/{codCorrSol}/{accion}', [EquipoController::class, 'resolverVacaciones'])
            ->whereIn('accion', ['aprobar', 'rechazar']);

        // Autorizar permisos — el jefe ("Administrador de Sede" del formato) autoriza o rechaza
        Route::get('/permisos',                                           [PermisoController::class, 'equipo']);
        Route::get('/permisos/{empresa}/{id}',                            [PermisoController::class, 'equipoShow'])->whereNumber('id');
        Route::get('/permisos/{empresa}/{id}/documentos/{doc}',           [PermisoController::class, 'equipoDocumento'])->whereNumber(['id', 'doc']);
        Route::post('/permisos/{empresa}/{id}/{accion}',                  [PermisoController::class, 'equipoResolver'])
            ->whereNumber('id')->whereIn('accion', ['autorizar', 'rechazar']);
    });

    // Mis permisos — el trabajador solicita (formato de autorización de permisos)
    Route::prefix('permisos')->group(function () {
        Route::get('/motivos',                 [PermisoController::class, 'motivos']);
        Route::get('/',                        [PermisoController::class, 'index']);
        Route::post('/',                       [PermisoController::class, 'store']);
        Route::get('/documentos/{doc}',        [PermisoController::class, 'documento'])->whereNumber('doc');
        Route::delete('/documentos/{doc}',     [PermisoController::class, 'quitarDocumento'])->whereNumber('doc');
        Route::get('/{id}',                    [PermisoController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/documentos',        [PermisoController::class, 'agregarDocumento'])->whereNumber('id');
        Route::post('/{id}/cancelar',          [PermisoController::class, 'cancelar'])->whereNumber('id');
    });
});
