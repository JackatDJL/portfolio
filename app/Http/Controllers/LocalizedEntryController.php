<?php

namespace App\Http\Controllers;

use App\Http\Middleware\PublicLocalizedResponse;
use App\Support\I18n\PublishedTranslations;
use Illuminate\Http\Request;
use Statamic\Facades\Entry;

final class LocalizedEntryController
{
    public function __invoke(Request $request, PublishedTranslations $translations, string $locale, ?string $path = null)
    {
        $source = Entry::findByUri('/'.trim($path ?? '', '/'));
        if ($source instanceof \Statamic\Structures\Page) {
            $source = $source->entry();
        }
        abort_unless($source && $localized = $translations->entry($source, $locale), 404);

        $localized->setSupplement('portfolio_language', $locale);
        $stateless = in_array($source->collectionHandle(), ['projects', 'posts', 'publications'], true)
            && ! $request->isLivePreview()
            && PublicLocalizedResponse::eligible($request);
        $localized->setSupplement('portfolio_stateless', $stateless);
        $previousLocale = app()->getLocale();
        app()->setLocale($locale);

        try {
            $response = $localized->toResponse($request);
            $response->headers->set('Content-Language', $locale);
            $response->headers->set('Cache-Control', 'private, no-store');
            if ($stateless && ! $response->headers->has('X-Statamic-Protected') && ! $response->headers->has('Set-Cookie')
                && str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
                $request->attributes->set(PublicLocalizedResponse::ELIGIBLE, true);
            }

            return $response;
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
