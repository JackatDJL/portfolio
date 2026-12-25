<?php

namespace App\Tags;

use App\Support\I18n\Languages;
use App\Support\I18n\PublishedTranslations;
use Statamic\Tags\Collection\Collection;

final class PortfolioCollection extends Collection
{
    public function index()
    {
        if (app()->getLocale() === Languages::SOURCE || ! request()->routeIs('portfolio.localized-index')) {
            return parent::index();
        }

        return $this->output($this->publishedEntries());
    }

    public function count()
    {
        return request()->routeIs('portfolio.localized-index')
            ? $this->publishedEntries()->count()
            : parent::count();
    }

    private function publishedEntries()
    {
        $limit = $this->params->get('limit');
        unset($this->params['limit']);
        $locale = app()->getLocale();
        $translations = app(PublishedTranslations::class);
        $entries = $this->entries()->get()->map(function ($entry) use ($locale, $translations) {
            $localized = $translations->entry($entry, $locale);
            if ($localized) {
                $localized->setSupplement('portfolio_entry_url', '/'.$locale.$entry->uri());
            }

            return $localized;
        })->filter()->values();

        return $limit ? $entries->take((int) $limit) : $entries;
    }
}
