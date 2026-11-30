<?php

use App\Http\Controllers\AccionTicketController;
use App\Http\Controllers\AdjuntoController;
use App\Http\Controllers\Auth\AutenticacionController;
use App\Http\Controllers\Auth\RecuperacionController;
use App\Http\Controllers\Auth\RegistroController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\BusquedaController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DerivacionController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\NavegacionController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PreferenciaController;
use App\Http\Controllers\RecepcionDocentesController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

// Comprobación de disponibilidad de la API. No consulta la base de datos.
Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'app' => config('app.name'),
    'timestamp' => now()->toIso8601String(),
]));

// ---------- Público ----------
Route::get('/perfiles', [CatalogoController::class, 'perfiles']);
Route::get('/paginas', [NavegacionController::class, 'paginas']);
Route::post('/visitas', [NavegacionController::class, 'visitar'])->middleware('throttle:120,1');

// CU7: base de conocimiento y chatbot públicos (secuencia 1: auto-resolución)
Route::get('/faq', [FaqController::class, 'index']);
Route::get('/faq/{faq}', [FaqController::class, 'show'])->whereNumber('faq');
Route::middleware('throttle:chatbot')->group(function () {
    Route::get('/chatbot', [ChatbotController::class, 'show']);
    Route::post('/chatbot/mensajes', [ChatbotController::class, 'enviar']);
    Route::post('/chatbot/finalizar', [ChatbotController::class, 'finalizar']);
});

// Recepción de respuestas de docentes sin cron en el servidor: la dispara un servicio externo de
// tareas programadas con el token GMAIL_TOKEN_REVISION. Sin token: 404.
Route::post('/sistema/revisar-respuestas-docentes', RecepcionDocentesController::class)->middleware('throttle:6,1');

// ---------- CU1: autenticación SPA (sesión con cookies) ----------
Route::prefix('auth')->name('auth.')->group(function () {
    Route::middleware('throttle:autenticacion')->group(function () {
        Route::post('/login', [AutenticacionController::class, 'login'])->name('login');
        Route::post('/registro', [RegistroController::class, 'registrar'])->name('registro');
        Route::post('/verificar-correo', [RegistroController::class, 'verificar'])->name('verificar');
        Route::post('/reenviar-codigo', [RegistroController::class, 'reenviar'])->name('reenviar');
        Route::post('/olvide-contrasena', [RecuperacionController::class, 'enviarEnlace'])->name('olvide');
        Route::post('/restablecer-contrasena', [RecuperacionController::class, 'restablecer'])->name('restablecer');
    });

    Route::middleware(['auth:sanctum', 'activo'])->group(function () {
        Route::get('/usuario', [AutenticacionController::class, 'usuario'])->name('usuario');
        Route::post('/logout', [AutenticacionController::class, 'logout'])->name('logout');
    });
});

// ---------- Con sesión ----------
Route::middleware(['auth:sanctum', 'activo'])->group(function () {
    // Consultas frecuentes del frontend: no se registran en la bitácora de accesos.
    Route::get('/menus', [NavegacionController::class, 'menus']);
    Route::get('/notificaciones/resumen', [NotificacionController::class, 'resumen']);
    Route::get('/preferencias', [PreferenciaController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'activo', 'acceso'])->group(function () {
    // CU1: cuenta propia
    Route::put('/perfil', [PerfilController::class, 'actualizar'])->name('perfil.actualizar');
    Route::put('/perfil/contrasena', [PerfilController::class, 'cambiarContrasena'])->name('perfil.contrasena');

    // CU2: dashboard, preferencias visuales, búsqueda global
    Route::get('/dashboard', [DashboardController::class, 'show']);
    Route::put('/preferencias', [PreferenciaController::class, 'update']);
    Route::get('/buscar', BusquedaController::class);

    // CU5: notificaciones
    Route::get('/notificaciones', [NotificacionController::class, 'index']);
    Route::patch('/notificaciones/{notificacion}/leida', [NotificacionController::class, 'marcarLeida']);
    Route::post('/notificaciones/leer-todas', [NotificacionController::class, 'marcarTodas']);

    // CU1: gestión de usuarios
    Route::get('/roles', [CatalogoController::class, 'roles'])->middleware('permission:usuarios.ver');
    Route::get('/usuarios', [UsuarioController::class, 'index'])->middleware('permission:usuarios.ver');
    Route::get('/usuarios/{usuario}', [UsuarioController::class, 'show'])->middleware('permission:usuarios.ver');
    Route::post('/usuarios', [UsuarioController::class, 'store'])->middleware('permission:usuarios.crear');
    Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])->middleware('permission:usuarios.editar');
    Route::patch('/usuarios/{usuario}/estado', [UsuarioController::class, 'estado'])->middleware('permission:usuarios.editar');

    // CU3-CU6: tickets
    Route::middleware('permission:tickets.ver')->group(function () {
        Route::get('/catalogos/tickets', [CatalogoController::class, 'tickets']);
        Route::get('/tickets', [TicketController::class, 'index']);
        Route::get('/tickets/{ticket}', [TicketController::class, 'show']);
        Route::post('/tickets/{ticket}/mensajes', [AccionTicketController::class, 'mensaje']);
        Route::post('/tickets/{ticket}/cancelar', [AccionTicketController::class, 'cancelar']);
        Route::get('/adjuntos/{adjunto}', [AdjuntoController::class, 'descargar']);
    });
    Route::post('/tickets', [TicketController::class, 'store'])->middleware('permission:tickets.crear');
    Route::post('/chatbot/borrador', [ChatbotController::class, 'borrador'])->middleware(['permission:tickets.crear', 'throttle:chatbot']);

    Route::middleware('permission:tickets.atender|tickets.supervisar')->group(function () {
        Route::patch('/tickets/{ticket}/clasificacion', [AccionTicketController::class, 'clasificar']);
        Route::get('/unidades-externas', [CatalogoController::class, 'unidadesActivas']);
    });
    Route::middleware('permission:tickets.atender')->group(function () {
        Route::post('/tickets/{ticket}/resolver', [AccionTicketController::class, 'resolver']);
        Route::post('/tickets/{ticket}/escalar', [AccionTicketController::class, 'escalar'])->middleware('permission:tickets.escalar');
        Route::post('/tickets/{ticket}/devolver', [AccionTicketController::class, 'devolver'])->middleware('permission:tickets.devolver');
        Route::post('/tickets/{ticket}/derivar', [AccionTicketController::class, 'derivar'])->middleware('permission:tickets.derivar');
        Route::post('/tickets/{ticket}/respuesta-externa', [AccionTicketController::class, 'respuestaExterna'])->middleware('permission:tickets.derivar');
        // Derivación al docente de la materia (Soporte N1 y N2).
        Route::get('/docentes', [CatalogoController::class, 'docentes']);
        Route::post('/tickets/{ticket}/derivar-docente', [AccionTicketController::class, 'derivarDocente']);
        Route::post('/tickets/{ticket}/respuesta-docente', [AccionTicketController::class, 'respuestaDocente']);
    });
    Route::middleware('permission:tickets.supervisar')->group(function () {
        Route::get('/tecnicos', [CatalogoController::class, 'tecnicos']);
        Route::patch('/tickets/{ticket}/asignacion', [AccionTicketController::class, 'reasignar']);
    });
    Route::middleware('permission:derivaciones.revisar')->group(function () {
        Route::get('/derivaciones', [DerivacionController::class, 'index']);
        Route::post('/tickets/{ticket}/revision-derivacion', [AccionTicketController::class, 'revisarDerivacion']);
    });

    // Catálogos administrables
    Route::middleware('permission:catalogos.gestionar')->prefix('admin')->group(function () {
        Route::get('/categorias', [CatalogoController::class, 'listarCategorias']);
        Route::post('/categorias', [CatalogoController::class, 'guardarCategoria']);
        Route::put('/categorias/{categoria}', [CatalogoController::class, 'guardarCategoria']);
        Route::get('/unidades', [CatalogoController::class, 'listarUnidades']);
        Route::post('/unidades', [CatalogoController::class, 'guardarUnidad']);
        Route::put('/unidades/{unidad}', [CatalogoController::class, 'guardarUnidad']);
    });

    // CU7: gestión de la base de conocimiento
    Route::middleware('permission:faq.gestionar')->prefix('admin')->group(function () {
        Route::get('/faq', [FaqController::class, 'administrar']);
        Route::post('/faq', [FaqController::class, 'guardar']);
        Route::put('/faq/{faq}', [FaqController::class, 'guardar']);
    });

    // CU8: reportes y bitácora
    Route::get('/reportes', ReporteController::class)->middleware('permission:reportes.ver');
    Route::get('/bitacora', [BitacoraController::class, 'index'])->middleware('permission:bitacora.ver');
});
