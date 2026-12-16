<?php

use App\Http\Middleware\SdmCallbackAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');
        $middleware->trustProxies(at: '*');
        $middleware->alias(['sdm.callback.access' => SdmCallbackAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->context(fn () => [
            'user_id' => auth()->id(),
            'url' => request()->fullUrl(),
            'panel' => request()->segment(1),
        ]);

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->expectsJson()) {
                return response()->view('errors.404', [], 404);
            }
        });

        $exceptions->respond(function (Response $response) {
            if ($response->getStatusCode() === 500 && ! config('app.debug')) {
                return response()->view('errors.500', [], 500);
            }

            return $response;
        });
    })->create();
