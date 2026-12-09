<?php

use App\Http\Middleware\AgentContentNegotiation;
use App\Http\Middleware\CvAccess;
use App\Http\Middleware\PublicLocalizedResponse;
use App\Support\AgentMarkdown;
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
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));
        $middleware->web(
            prepend: [PublicLocalizedResponse::class],
            append: [CvAccess::class, AgentContentNegotiation::class],
        );
        $middleware->validateCsrfTokens(except: [
            'cv/private-data',
            'cv/private-signature',
            'cv/token-exchange',
            'applications/analytics/page-view',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, \Throwable $exception, Request $request): Response {
            if (CvAccess::applies($request)) {
                $response->headers->set('Cache-Control', 'private, no-store');
                $response->headers->set('Referrer-Policy', 'no-referrer');
            }

            return $response;
        });
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            return AgentMarkdown::shouldRenderMarkdown($request)
                ? AgentMarkdown::notFoundResponse()
                : null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => AgentMarkdown::shouldRenderJson($request),
        );
    })->create();
