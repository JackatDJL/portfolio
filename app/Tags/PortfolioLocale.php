<?php

namespace App\Tags;

use App\Support\I18n\CvLocale;
use App\Support\I18n\Languages;
use App\Support\I18n\PublishedTranslations;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;

final class PortfolioLocale extends Tags
{
    /** @return list<array{code: string, name: string, path: string, absolute_url: string, active: bool}> */
    public function alternates(): array
    {
        $id = $this->context->get('id');
        if ($id instanceof Value) {
            $id = $id->value();
        }
        $entry = is_string($id) ? Entry::find($id) : null;
        $paths = request()->routeIs('cv.show', 'portfolio.localized-cv')
            ? CvLocale::publicAlternates()
            : ($entry ? app(PublishedTranslations::class)->alternates($entry) : []);

        $catalog = app(Languages::class)->catalog();
        $base = rtrim((string) (GlobalSet::find('site')?->inDefaultSite()?->value('website_url') ?: config('app.url')), '/');
        $links = [];
        foreach ($paths as $code => $path) {
            $links[] = [
                'code' => $code,
                'name' => $catalog[$code],
                'path' => $path,
                'absolute_url' => $base.$path,
                'active' => ('/'.trim(request()->path(), '/')) === $path,
            ];
        }

        return $links;
    }
}
