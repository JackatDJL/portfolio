<?php

namespace App\Http\Controllers;

use App\Support\I18n\Languages;
use App\Support\I18n\LocalizedLanding;
use Illuminate\Http\Response;
use Statamic\View\View;

final class LocalizedIndexController
{
    public const INDEXES = [
        'projekte' => ['projects/index', 'portfolio.projects'],
        'blog' => ['posts/index', 'portfolio.blog'],
        'publikationen' => ['publications/index', 'cv.publications'],
    ];

    public function __invoke(Languages $languages, LocalizedLanding $landing, string $locale, string $index = ''): Response
    {
        abort_unless(in_array($locale, $languages->targets(), true), 404);
        $data = [];
        if (isset(LocalizedLanding::ROUTES[$index])) {
            $data = $landing->globals($index, $locale);
            $template = LocalizedLanding::ROUTES[$index];
            $title = $index === '' ? 'portfolio.home' : 'portfolio.now';
        } else {
            abort_unless(isset(self::INDEXES[$index]), 404);
            [$template, $title] = self::INDEXES[$index];
        }
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            return response((new View)->layout('layout')->template($template)->with([...$data,
                'is_homepage' => $index === '',
                'title' => __($title),
                'portfolio_language' => $locale,
            ])->render())->header('Content-Language', $locale)->header('Cache-Control', 'private, no-store');
        } finally {
            app()->setLocale($previous);
        }
    }
}
