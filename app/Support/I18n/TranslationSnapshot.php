<?php

namespace App\Support\I18n;

use JsonException;

final class TranslationSnapshot
{
    /** A synced file may contain only approved text and source fingerprints. */
    public static function decode(string $json): ?array
    {
        try {
            $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($document) || array_keys($document) !== ['fields'] || ! is_array($document['fields'])
            || $document['fields'] === [] || array_is_list($document['fields'])) {
            return null;
        }

        foreach ($document['fields'] as $name => $record) {
            if (! preg_match('/^[a-z][a-z0-9_]*$/D', $name) || ! is_array($record)
                || array_diff(array_keys($record), ['source', 'source_leaves', 'translations'])
                || ! self::fingerprint($record['source'] ?? null)
                || ! is_array($record['translations'] ?? null) || array_is_list($record['translations'])
                || array_filter($record['translations'], fn ($value) => ! is_string($value) || trim($value) === '')) {
                return null;
            }

            $hashes = $record['source_leaves'] ?? [];
            if (! is_array($hashes) || array_filter($hashes, fn ($hash) => ! self::fingerprint($hash))) {
                return null;
            }
        }

        return $document['fields'];
    }

    private static function fingerprint(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
}
