<?php

namespace App\Support\I18n;

use Collator;
use Locale;
use ResourceBundle;
use Statamic\Facades\GlobalSet;

final class Languages
{
    public const SOURCE = 'de';

    /** @return array<string, string> */
    public function catalog(): array
    {
        $languages = [];
        foreach (ResourceBundle::getLocales('') as $locale) {
            $code = Locale::getPrimaryLanguage($locale);
            if (! preg_match('/^[a-z]{2,3}$/D', $code) || in_array($code, ['und', 'zxx'], true)) {
                continue;
            }

            $languages[$code] ??= Locale::getDisplayLanguage($code, 'de');
        }

        $collator = new Collator('de');
        $collator->asort($languages);

        return $languages;
    }

    /** @return list<string> */
    public function targets(): array
    {
        $settings = GlobalSet::find('languages')?->inDefaultSite();
        $codes = (array) ($settings?->value('targets') ?? ['en']);
        $catalog = $this->catalog();

        return array_values(array_unique(array_filter(
            $codes,
            fn ($code) => is_string($code) && $code !== self::SOURCE && isset($catalog[$code]),
        )));
    }
}
