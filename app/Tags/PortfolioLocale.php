<?php

namespace App\Tags;

use App\Http\Controllers\LocalizedIndexController;
use App\Support\I18n\CvLocale;
use App\Support\I18n\Languages;
use App\Support\I18n\LocalizedLanding;
use App\Support\I18n\PublishedTranslations;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;

final class PortfolioLocale extends Tags
{
    private const NAVIGATION_LABELS = [
        '/' => 'portfolio.home',
        '/aktuell' => 'portfolio.now',
        '/projekte' => 'portfolio.projects',
        '/blog' => 'portfolio.blog',
        '/publikationen' => 'cv.publications',
        '/cv' => 'cv.title',
        '/lebenslauf' => 'cv.title',
        '/about' => 'portfolio.about',
        '/contact' => 'portfolio.contact',
        '/privacy' => 'portfolio.privacy',
    ];

    public function navigationLabel(): string
    {
        $path = (string) $this->params->get('path');
        $label = (string) $this->params->get('label');
        $locale = app()->getLocale();

        if ($locale === Languages::SOURCE || ! isset(self::NAVIGATION_LABELS[$path])) {
            return e($label);
        }

        return e(__(self::NAVIGATION_LABELS[$path], [], $locale));
    }

    public function navigationUrl(): string
    {
        $url = (string) $this->params->get('path');
        $locale = app()->getLocale();
        if ($locale === Languages::SOURCE || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return e($url);
        }

        if (isset(LocalizedIndexController::INDEXES[trim($url, '/')])
            && in_array($locale, app(Languages::class)->targets(), true)) {
            return e('/'.$locale.$url);
        }

        $path = trim($url, '/');
        if (isset(LocalizedLanding::ROUTES[$path]) && app(LocalizedLanding::class)->available($path, $locale)) {
            return e('/'.$locale.($url === '/' ? '' : $url));
        }

        if ($url === '/cv') {
            return e(CvLocale::publicAlternates()[$locale] ?? $url);
        }

        $entry = Entry::findByUri($url);
        if ($entry instanceof \Statamic\Structures\Page) {
            $entry = $entry->entry();
        }

        return e($entry ? (app(PublishedTranslations::class)->alternates($entry)[$locale] ?? $url) : $url);
    }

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

        $index = request()->routeIs('portfolio.localized-index')
            ? (request()->route('index') ?? '')
            : trim(request()->path(), '/');
        if (isset(LocalizedIndexController::INDEXES[$index])) {
            $paths = [Languages::SOURCE => '/'.$index];
            foreach (app(Languages::class)->targets() as $locale) {
                $paths[$locale] = '/'.$locale.'/'.$index;
            }
        }

        if (isset(LocalizedLanding::ROUTES[$index])) {
            $source = '/'.$index;
            $paths = [Languages::SOURCE => $source];
            foreach (app(Languages::class)->targets() as $locale) {
                if (app(LocalizedLanding::class)->available($index, $locale)) {
                    $paths[$locale] = '/'.$locale.($index === '' ? '' : $source);
                }
            }
            if (count($paths) === 1) {
                $paths = [];
            }
        }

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
