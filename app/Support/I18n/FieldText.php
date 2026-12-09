<?php

namespace App\Support\I18n;

use InvalidArgumentException;

final class FieldText
{
    /** Grid field paths with editable text leaves. Other keys stay in the source. */
    private const GRID_TEXT = [
        'knowledge' => ['category', 'items.label'],
        'soft_skills' => ['label', 'context'],
        'social_links' => ['label'],
        'homepage_links' => ['label'],
        'links' => ['label'],
    ];

    public function __construct(private readonly BardText $bard) {}

    /** @return array<string, string> */
    public function leaves(string $field, string|array $source): array
    {
        if (is_string($source)) {
            return ['text' => $source];
        }
        if (! isset(self::GRID_TEXT[$field])) {
            return $this->bard->leaves($source);
        }

        $text = [];
        $this->grid($source, self::GRID_TEXT[$field], '', function (string &$value, string $key) use (&$text) {
            if (trim($value) !== '') {
                $text[$key] = $value;
            }
        });

        return $text;
    }

    public function apply(string $field, string|array $source, array $translations): string|array
    {
        if (is_string($source)) {
            return $translations['text'] ?? '';
        }
        if (! isset(self::GRID_TEXT[$field])) {
            return $this->bard->apply($source, $translations);
        }

        if (array_diff_key($translations, $this->leaves($field, $source)) !== []) {
            throw new InvalidArgumentException('Grid translation contains unknown text.');
        }
        $this->grid($source, self::GRID_TEXT[$field], '', function (string &$value, string $key) use ($translations) {
            if (array_key_exists($key, $translations)) {
                $value = $translations[$key];
            }
        });

        return $source;
    }

    private function grid(array &$rows, array $paths, string $prefix, callable $visit): void
    {
        foreach ($rows as $index => &$row) {
            if (! is_array($row)) {
                continue;
            }

            foreach ($paths as $path) {
                [$field, $nested] = array_pad(explode('.', $path, 2), 2, null);
                $key = $prefix.'/'.$index.'/'.$field;
                if ($nested === null && is_string($row[$field] ?? null)) {
                    $visit($row[$field], $key);
                }
                if ($nested !== null && is_array($row[$field] ?? null)) {
                    $this->grid($row[$field], [$nested], $key, $visit);
                }
            }
        }
    }
}
