<?php

namespace App\Support\I18n;

use Statamic\Entries\Entry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PublishedTranslations
{
    public function __construct(
        private readonly TranslationStore $store,
        private readonly EditorialFields $editorial,
        private readonly FieldText $fieldText,
        private readonly Languages $languages,
    ) {}

    public function entry(Entry $entry, string $locale): ?Entry
    {
        $fields = $this->fields('entry--'.$entry->id(), $locale);
        if ($fields === null) {
            return null;
        }

        return (clone $entry)->merge($fields);
    }

    /** @return array<string, string>|null Published fields, reconstructed against their exact source. */
    public function fields(string $reference, string $locale, ?array $only = null): ?array
    {
        if (! in_array($locale, $this->languages->targets(), true)) {
            return null;
        }

        $snapshot = $this->store->published($reference, $locale);
        if ($snapshot === null) {
            return null;
        }

        try {
            $source = $this->editorial->fields($reference);
        } catch (NotFoundHttpException) {
            return null;
        }
        if ($only !== null) {
            $source = array_intersect_key($source, array_flip($only));
        }
        if ($source === []) {
            return null;
        }

        $translated = [];
        foreach ($source as $field => $value) {
            $record = $snapshot[$field] ?? [];
            if (($record['source'] ?? null) !== hash('sha256', json_encode($value, JSON_THROW_ON_ERROR))) {
                return null;
            }

            $text = $this->fieldText->leaves($field, $value);
            $values = $record['translations'] ?? [];
            if (! is_array($values) || array_diff_key($text, $values) || array_diff_key($values, $text)
                || array_filter($values, fn ($item) => ! is_string($item) || trim($item) === '')) {
                return null;
            }

            $translated[$field] = $this->fieldText->apply($field, $value, $values);
        }

        return $translated;
    }

    /** @return array<string, string> */
    public function alternates(Entry $entry): array
    {
        $path = $entry->uri();
        if (! is_string($path) || ! str_starts_with($path, '/')) {
            return [];
        }

        $urls = [Languages::SOURCE => $path];
        foreach ($this->languages->targets() as $locale) {
            if ($this->fields('entry--'.$entry->id(), $locale) !== null) {
                $urls[$locale] = '/'.$locale.($path === '/' ? '' : $path);
            }
        }

        return count($urls) > 1 ? $urls : [];
    }
}
