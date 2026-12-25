<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Statamic\Contracts\Entries\Entry;
use Statamic\Events\ResponseCreated;
use Symfony\Component\HttpFoundation\Response;

final class PublicLocalizedResponse
{
    public const ELIGIBLE = 'portfolio_public_localized_response';

    public static function eligible(Request $request): bool
    {
        return $request->isMethod('GET')
            && $request->query->count() === 0
            && ! $request->headers->has('Cookie')
            && ! $request->headers->has('Authorization')
            && ! config('app.debug')
            && $request->user() === null;
    }

    public static function includeGermanEntry(ResponseCreated $event): void
    {
        $request = request();
        $entry = $event->data;
        if (! $request->is('projekte/*', 'blog/*', 'publikationen/*')
            || ! $entry instanceof Entry
            || ! in_array($entry->collectionHandle(), ['projects', 'posts', 'publications'], true)
            || $request->isLivePreview()
            || ! self::eligible($request)) {
            return;
        }

        $response = $event->response;
        if ($response->headers->has('X-Statamic-Protected') || $response->headers->has('Set-Cookie')
            || ! str_starts_with($response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            return;
        }

        // The layout's CSRF meta tag is used by CV routes only.
        $response->setContent(preg_replace('/<meta name="csrf-token" content="[^"]*">/', '', $response->getContent()));
        $response->headers->set('Content-Language', 'de');
        $request->attributes->set(self::ELIGIBLE, true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->attributes->get(self::ELIGIBLE) || $response->getStatusCode() !== 200
            || ! str_starts_with($response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            return $response;
        }

        // The layout omits CSRF state for these responses. Session middleware can
        // still add cookies on its way out, so remove them outside its pipeline.
        $response->headers->remove('Set-Cookie');
        $response->setVary(['Cookie', 'Authorization', 'Accept'], false);
        $response->headers->set('Cache-Control', 'public, max-age=0, must-revalidate');
        $response->setEtag(hash('sha256', $request->getUri().'|'.$response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
