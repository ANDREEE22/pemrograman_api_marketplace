<?php

use App\Http\Middleware\EnsureRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;


return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias([
        'role' => EnsureRole::class,
    ]);

    $middleware->api(prepend: [
    \App\Http\Middleware\ValidasiJsonBody::class,
]);

    $middleware->redirectGuestsTo(
        fn (Request $request) => $request->is('api/*') ? null : route('login')
    );
})
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            [$status, $code, $message, $details] = match (true) {
    $e instanceof ValidationException => [
        422, 'VALIDATION_ERROR', 'Data tidak valid.', $e->errors(),
    ],
    $e instanceof AuthenticationException => [
        401, 'UNAUTHENTICATED', 'Token tidak valid atau tidak ada.', null,
    ],
    $e instanceof ModelNotFoundException => [
        404, 'NOT_FOUND', 'Data tidak ditemukan.', null,
    ],
    $e instanceof BadRequestHttpException => [
    400, 'BAD_REQUEST', 'Format permintaan tidak valid.', null,
],
    $e instanceof HttpException => [
    $e->getStatusCode(),
    match ($e->getStatusCode()) {
        401 => 'UNAUTHENTICATED',
        403 => 'FORBIDDEN',
        404 => 'NOT_FOUND',
        405 => 'METHOD_NOT_ALLOWED',
        413 => 'PAYLOAD_TOO_LARGE',
        415 => 'UNSUPPORTED_MEDIA_TYPE',
        429 => 'TOO_MANY_REQUESTS',
        default => 'HTTP_ERROR',
    },
    $e->getStatusCode() === 404
        ? 'Data tidak ditemukan.'
        : ($e->getMessage() ?: 'Permintaan gagal.'),
    null,
],
    default => [
        500, 'SERVER_ERROR', 'Terjadi kesalahan pada server.', null,
    ],
};

            return response()->json([
                'error' => [
                    'code' => $code,
                    'message' => $message,
                    'details' => $details,
                ],
            ], $status);
        });
    })
    ->create();