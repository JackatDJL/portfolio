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

    /** Returns true when Markdown has a higher effective quality than HTML. */
    public static function prefersMarkdown(Request $request): bool
    {
        $ranges = self::parseAcceptHeader((string) $request->header('Accept', ''));
        $markdownQuality = self::qualityFor('text/markdown', $ranges);
        $htmlQuality = self::qualityFor('text/html', $ranges);

        return $markdownQuality > 0 && $markdownQuality > $htmlQuality;
    }

    /** Keeps Laravel's existing JSON error response policy in one place. */
    public static function shouldRenderJson(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    /** Returns true when the request should receive a negotiated Markdown response. */
    public static function shouldRenderMarkdown(Request $request): bool
    {
        return ! self::shouldRenderJson($request) && self::prefersMarkdown($request);
    }

    /** Parses the relevant Accept media ranges and their quality values. */
    private static function parseAcceptHeader(string $accept): array
    {
        $ranges = [];

        foreach (explode(',', $accept) as $range) {
            $parts = explode(';', trim($range));
            $mediaType = strtolower(trim((string) array_shift($parts)));

            if (! in_array($mediaType, ['*/*', 'text/*', 'text/markdown', 'text/html'], true)) {
                continue;
            }

            $quality = 1.0;
            $valid = true;

            foreach ($parts as $parameter) {
                if (! preg_match('/^q\s*=\s*(.+)$/i', trim($parameter), $match)) {
                    continue;
                }

                if (! preg_match('/^(?:0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/', trim($match[1]))) {
                    $valid = false;
                    break;
                }

                $quality = (float) trim($match[1]);
                break;
            }

            if ($valid) {
                $ranges[] = ['media_type' => $mediaType, 'quality' => $quality];
            }
        }

        return $ranges;
    }

    /** Returns the quality from the most specific range matching a media type. */
    private static function qualityFor(string $mediaType, array $ranges): float
    {
        $type = explode('/', $mediaType, 2)[0];
        $bestSpecificity = -1;
        $quality = 0.0;

        foreach ($ranges as $range) {
            $specificity = match ($range['media_type']) {
                $mediaType => 2,
                $type.'/*' => 1,
                '*/*' => 0,
                default => -1,
            };

            if ($specificity > $bestSpecificity) {
                $bestSpecificity = $specificity;
                $quality = $range['quality'];
            } elseif ($specificity === $bestSpecificity) {
                $quality = max($quality, $range['quality']);
            }
        }

        return $bestSpecificity < 0 ? 0.0 : $quality;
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
