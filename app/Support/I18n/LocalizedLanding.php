<?php

namespace App\Support\I18n;

use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;

final class LocalizedLanding
{
    public const ROUTES = ['' => 'home', 'aktuell' => 'now/index'];

    public function __construct(private readonly PublishedTranslations $translations) {}

    public function available(string $path, string $locale): bool
    {
        return $this->translations->fields('global--now', $locale) !== null
            && ($path !== '' || $this->translations->fields('global--home', $locale) !== null);
    }

    public function globals(string $path, string $locale): array
    {
        $globals = [];
        foreach ($path === '' ? ['home', 'now'] : ['now'] as $handle) {
            $source = GlobalSet::find($handle)?->inDefaultSite();
            $fields = $this->translations->fields('global--'.$handle, $locale);
            abort_unless($source && $fields !== null, 404);

            $values = (clone $source)->merge($fields)->toAugmentedArray();
            foreach ($handle === 'home' ? ['featured_projects', 'featured_posts', 'featured_publications'] : ['items'] as $field) {
                $values[$field] = [];
                foreach ((array) $source->get($field, []) as $id) {
                    $entry = Entry::find($id);
                    $localized = $entry ? $this->translations->entry($entry, $locale) : null;
                    if ($localized) {
                        $localized->setSupplement('portfolio_entry_url', '/'.$locale.$entry->uri());
                        $values[$field][] = $localized;
                    }
                }
            }

            $globals[$handle] = $values;
        }

        return $globals;
    }
}
