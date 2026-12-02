<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Inertia::handleExceptionsUsing($this->renderErrorPage(...));
    }

    private function renderErrorPage(ExceptionResponse $response): ?ExceptionResponse
    {
        $status = $response->statusCode();

        if ($status < 400 || $response->request->is('api/*') || $response->request->expectsJson()) {
            return null;
        }

        if ($status >= 500 && config('app.debug')) {
            return null;
        }

        return $response->render('Error', [
            'error' => ['status' => $status, 'message' => Response::$statusTexts[$status] ?? 'Error'],
        ]);
    }
}
