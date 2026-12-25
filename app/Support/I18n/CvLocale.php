<?php

namespace App\Support\I18n;

use App\Support\CvProfileContentResolver;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Statamic\Events\EntryCreating;
use Statamic\Facades\Entry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class CvLocale
{
    public static function boot(): void
    {
        Event::listen(EntryCreating::class, function (EntryCreating $event) {
            $entry = $event->entry;
            if ($entry->collectionHandle() !== 'cv_profiles' || $entry->value('output_language')) {
                return;
            }

            $templateId = $entry->value('content_template');
            $templateId = is_array($templateId) ? reset($templateId) : $templateId;
            $template = $templateId ? Entry::find($templateId) : null;
            $language = $template && $template->collectionHandle() === 'cv_profile_templates' && $template->published()
                ? $template->value('output_language')
                : null;
            $entry->set('output_language', self::normalize($language));
        });
    }

    /** @return array<string, string> */
    public static function publicAlternates(): array
    {
        $paths = [Languages::SOURCE => '/cv'];
        foreach (array_intersect(['en', 'ja'], app(Languages::class)->targets()) as $locale) {
            try {
                app(CvProfileContentResolver::class)->resolve(locale: $locale);
                $paths[$locale] = '/'.$locale.'/cv';
            } catch (NotFoundHttpException) {
                continue;
            }
        }

        return count($paths) > 1 ? $paths : [];
    }

    public static function date(CarbonInterface|string|null $date, string $locale): string
    {
        $date = $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);

        return $date->locale($locale)->translatedFormat(match ($locale) {
            'ja' => 'Y年n月j日',
            'en' => 'j F Y',
            default => 'j. F Y',
        });
    }

    public static function monthFormat(string $locale): string
    {
        return $locale === 'ja' ? 'Y年n月' : 'm/Y';
    }

    public static function normalize(mixed $code): string
    {
        return is_string($code) && isset(app(Languages::class)->catalog()[$code]) ? $code : Languages::SOURCE;
    }
}
