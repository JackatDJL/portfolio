<?php

namespace App\Support\I18n;

use InvalidArgumentException;

final class BardText
{
    private const SET_TEXT = [
        'callout' => ['title'],
        'figure' => ['alt', 'caption'],
        'quote' => ['quote'],
        'wide_content' => ['title'],
    ];

    /** @return array<string, string> */
    public function leaves(array $document): array
    {
        $text = [];
        $this->visit($document, '', function (array &$node, string $key) use (&$text) {
            if (trim($node['text']) !== '') {
                $text[$key] = $node['text'];
            }
        });

        return $text;
    }

    /**
     * Replace only text in the source structure. Links, marks, sets, code and
     * media stay in the document and never enter the provider payload.
     */
    public function apply(array $document, array $translations): array
    {
        $source = $this->leaves($document);
        if (array_diff_key($source, $translations) !== [] || array_diff_key($translations, $source) !== []) {
            throw new InvalidArgumentException('Translation text does not match the Bard document.');
        }

        $this->visit($document, '', function (array &$node, string $key) use ($translations) {
            if (array_key_exists($key, $translations)) {
                $node['text'] = $translations[$key];
            }
        });

        return $document;
    }

    private function visit(array &$nodes, string $parent, callable $visit, string $scope = ''): void
    {
        foreach ($nodes as $index => &$node) {
            if (! is_array($node)) {
                continue;
            }

            $id = $node['attrs']['translationId'] ?? null;
            $key = is_string($id) && preg_match('/^[a-f0-9-]{36}$/D', $id)
                ? $scope.'@'.$id
                : $parent.'/'.$index;
            if (($node['type'] ?? null) === 'set') {
                $values = &$node['attrs']['values'];
                $set = is_array($values) ? ($values['type'] ?? null) : null;
                $setId = $node['attrs']['id'] ?? null;
                $setKey = is_string($setId) && preg_match('/^[a-zA-Z0-9_-]+$/D', $setId) ? $scope.'@set-'.$setId : $key;
                foreach (self::SET_TEXT[$set] ?? [] as $field) {
                    if (is_string($values[$field] ?? null)) {
                        $leaf = ['text' => &$values[$field]];
                        $visit($leaf, $setKey.'/'.$field);
                    }
                }
                if (in_array($set, ['callout', 'wide_content'], true) && is_array($values['body'] ?? null)) {
                    $bodyScope = $setKey.'/body/';
                    $this->visit($values['body'], rtrim($bodyScope, '/'), $visit, $bodyScope);
                }
                unset($values);

                continue;
            }

            if (($node['type'] ?? null) === 'text' && is_string($node['text'] ?? null)
                && ! in_array('code', array_column($node['marks'] ?? [], 'type'), true)) {
                $visit($node, $key);

                continue;
            }

            if (in_array($node['type'] ?? null, ['paragraph', 'heading', 'bulletList', 'orderedList', 'listItem', 'blockquote', 'table', 'tableRow', 'tableCell', 'tableHeader'], true)
                && is_array($node['content'] ?? null)) {
                $this->visit($node['content'], $key, $visit, $scope);
            }
        }
    }
}
