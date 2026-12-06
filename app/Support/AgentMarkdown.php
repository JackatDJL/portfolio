<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AgentMarkdown
{
    private const NOT_FOUND = <<<'MARKDOWN'
# Page not found

The page you requested does not exist. See the [site guide](/llms.txt), [sitemap](/sitemap.xml), or [homepage](/).
MARKDOWN;

    /** Returns true when an explicit Markdown preference outranks HTML. */
    public static function prefersMarkdown(Request $request): bool
    {
        $explicitMarkdown = false;

        foreach (explode(',', (string) $request->header('Accept', '')) as $range) {
            $parts = explode(';', trim($range));
            $mediaType = array_shift($parts);
            $parameters = $parts;

            if (strtolower(trim($mediaType)) !== 'text/markdown') {
                continue;
            }

            $quality = 1.0;
            foreach ($parameters as $parameter) {
                if (preg_match('/^\s*q\s*=\s*(0(?:\.\d+)?|1(?:\.0+)?)\s*$/i', $parameter, $match)) {
                    $quality = (float) $match[1];
                    break;
                }
            }

            if ($quality > 0) {
                $explicitMarkdown = true;
                break;
            }
        }

        return $explicitMarkdown
            && $request->prefers(['text/markdown', 'text/html']) === 'text/markdown';
    }

    /** Adds Accept to an existing Vary header without dropping other values. */
    public static function varyByAccept(Response $response): void
    {
        $vary = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $response->headers->get('Vary', '')),
        )));

        if (in_array('*', $vary, true)
            || in_array('accept', array_map('strtolower', $vary), true)) {
            return;
        }

        $vary[] = 'Accept';
        $response->headers->set('Vary', implode(', ', $vary));
    }

    /** Converts an existing 404 response while preserving its status and headers. */
    public static function convertNotFound(Response $response): Response
    {
        $response->setContent(self::NOT_FOUND."\n");
        $response->headers->set('Content-Type', 'text/markdown; charset=UTF-8');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->remove('Content-Length');
        self::varyByAccept($response);

        return $response;
    }

    /** Creates the negotiated response for Laravel-rendered missing routes. */
    public static function notFoundResponse(): Response
    {
        return new Response(self::NOT_FOUND."\n", 404, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Vary' => 'Accept',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-cache, private',
        ]);
    }
}
