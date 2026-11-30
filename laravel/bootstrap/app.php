<?php

use App\Http\Middleware\AsegurarUsuarioActivo;
use App\Http\Middleware\RegistrarAcceso;
use App\Services\Bitacora;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Autenticación SPA de Sanctum: sesión y cookies para los orígenes de SANCTUM_STATEFUL_DOMAINS.
        $middleware->statefulApi();

        $middleware->alias([
            'activo' => AsegurarUsuarioActivo::class,
            'acceso' => RegistrarAcceso::class,
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $esApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $esApi($request));

        // Identificador institucional repetido detectado por el índice único (registros simultáneos):
        // se responde como error de validación en lugar de un error del servidor.
        $exceptions->render(function (UniqueConstraintViolationException $e, Request $request) use ($esApi) {
            if ($esApi($request) && str_contains($e->getMessage(), 'users_identificador_perfil_uq')) {
                $mensaje = 'El identificador institucional ya está registrado por otro usuario con el mismo perfil.';

                return response()->json(['message' => $mensaje, 'errors' => ['identificador_institucional' => [$mensaje]]], 422);
            }
        });

        // Respuestas de error de la API en español.
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                return response()->json(['message' => 'No ha iniciado sesión.'], 401);
            }
        });

        $exceptions->render(function (UnauthorizedException|AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                Bitacora::registrar('acceso', 'denegado', $request->user(), recurso: $request->method().' '.$request->path());

                return response()->json(['message' => 'No tiene permiso para realizar esta acción.'], 403);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                $segundos = (int) ($e->getHeaders()['Retry-After'] ?? 60);

                return response()->json(
                    ['message' => "Demasiados intentos. Intente nuevamente en {$segundos} segundos."],
                    429,
                    $e->getHeaders(),
                );
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                return response()->json(['message' => 'El recurso solicitado no existe.'], 404);
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                return response()->json(['message' => 'Método no permitido.'], 405);
            }
        });

        $exceptions->render(function (TokenMismatchException|HttpException $e, Request $request) use ($esApi) {
            $codigo = $e instanceof HttpException ? $e->getStatusCode() : 419;
            if ($esApi($request) && $codigo === 419) {
                return response()->json(['message' => 'La sesión expiró. Recargue la página e intente de nuevo.'], 419);
            }
        });
    })->create();
