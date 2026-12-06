<?php

namespace App\Http\Middleware;

use App\Http\Controllers\SearchDocumentsController;
use App\Support\AgentMarkdown;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AgentContentNegotiation
{
    public function __construct(private SearchDocumentsController $documents) {}

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();
        $safeMethod = $request->isMethod('GET') || $request->isMethod('HEAD');

        if ($safeMethod && $path === '/' && AgentMarkdown::prefersMarkdown($request)) {
            $markdown = $this->documents->llms();
            AgentMarkdown::varyByAccept($markdown);

            return $markdown;
        }

        $response = $next($request);

        if ($safeMethod && $path === '/') {
            AgentMarkdown::varyByAccept($response);
        }

        if ($safeMethod && $response->getStatusCode() === 404) {
            AgentMarkdown::varyByAccept($response);

            if (AgentMarkdown::shouldRenderMarkdown($request)) {
                return AgentMarkdown::convertNotFound($response);
            }
        }

        return $response;
    }
}
