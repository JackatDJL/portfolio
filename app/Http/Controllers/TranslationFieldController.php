<?php

namespace App\Http\Controllers;

use App\Support\I18n\FieldText;
use App\Support\I18n\EditorialFields;
use App\Support\I18n\Languages;
use App\Support\I18n\TranslationStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Statamic\Facades\User;

final class TranslationFieldController
{
    public function __construct(
        private readonly TranslationStore $store,
        private readonly EditorialFields $editorial,
        private readonly FieldText $fieldText,
        private readonly Languages $languages,
    ) {}

    public function languages(): JsonResponse
    {
        abort_unless(User::current()?->isSuper(), 403);
        $catalog = $this->languages->catalog();

        return $this->response(['targets' => array_map(
            fn (string $code) => ['code' => $code, 'name' => $catalog[$code]],
            $this->languages->targets(),
        )]);
    }

    public function show(string $reference, string $locale, string $field): JsonResponse
    {
        $source = $this->source($reference, $locale, $field);
        $draft = $this->store->draft($reference, $locale);
        $public = $this->store->published($reference, $locale)[$field] ?? null;

        $publication = $this->store->publishedFingerprint($reference, $locale);

        return $this->response([
            'revision' => $draft['revision'],
            'publication' => $publication,
            'publication_changed' => isset($draft['published_base']) && $draft['published_base'] !== $publication,
            'source' => $source,
            'fingerprint' => $this->fingerprint($source),
            'text' => $this->fieldText->leaves($field, $source),
            'draft' => $draft['fields'][$field] ?? null,
            'published' => $public,
        ]);
    }

    public function update(Request $request, string $reference, string $locale, string $field): JsonResponse
    {
        $source = $this->source($reference, $locale, $field);
        $input = $request->validate([
            'revision' => ['present', 'nullable', 'string', 'max:36'],
            'source' => ['required', 'string', 'size:64'],
            'translations' => ['present', 'array'],
            'translations.*' => ['nullable', 'string', 'max:25000'],
            'publication' => ['sometimes', 'required', 'string', 'size:64'],
            'adopt_publication' => ['sometimes', 'boolean'],
            'confirmed' => ['sometimes', 'array'],
            'confirmed.*' => ['string'],
        ]);
        abort_unless(hash_equals($this->fingerprint($source), $input['source']), 409, 'Das Quellfeld wurde geändert.');

        $text = $this->fieldText->leaves($field, $source);
        $translated = array_filter($input['translations'], fn ($value) => is_string($value) && trim($value) !== '');
        abort_if(array_diff_key($translated, $text) !== [], 422, 'Unbekannter Textabschnitt.');
        $draft = $this->store->draft($reference, $locale);
        $fields = $draft['fields'];
        $previous = $fields[$field] ?? $this->store->published($reference, $locale)[$field] ?? [];
        $confirmed = $input['confirmed'] ?? [];
        $hashes = [];
        foreach ($text as $key => $leaf) {
            $sameTranslation = isset($translated[$key]) && ($previous['translations'][$key] ?? null) === $translated[$key];
            $hashes[$key] = $sameTranslation && ! in_array($key, $confirmed, true)
                ? ($previous['source_leaves'][$key] ?? hash('sha256', $leaf))
                : hash('sha256', $leaf);
        }
        $fields[$field] = [
            'source' => $input['source'],
            'source_leaves' => $hashes,
            'translations' => $translated,
            'value' => $this->fieldText->apply($field, $source, array_replace(array_fill_keys(array_keys($text), ''), $translated)),
        ];

        $adopt = $input['adopt_publication'] ?? false;
        abort_if($adopt && ! isset($input['publication']), 422);

        return $this->response($this->store->saveDraft(
            $reference, $locale, $input['revision'] ?? '', $fields, $input['publication'] ?? null, $adopt,
        ));
    }

    public function publish(Request $request, string $reference, string $locale): JsonResponse
    {
        $this->authorizeLocale($locale);
        $input = $request->validate(['revision' => ['required', 'uuid']]);
        $draft = $this->store->draft($reference, $locale);
        $fields = $this->editorial->fields($reference);
        abort_if($fields === [], 422, 'Es gibt keine übersetzbaren Inhalte.');
        $snapshot = [];
        $approved = $this->store->published($reference, $locale) ?? [];
        foreach ($fields as $field => $source) {
            $record = $draft['fields'][$field] ?? $approved[$field] ?? null;
            $hash = $this->fingerprint($source);
            abort_unless(($record['source'] ?? null) === $hash, 422, 'Unvollständige oder veraltete Übersetzung.');
            $text = $this->fieldText->leaves($field, $source);
            $translations = $record['translations'] ?? [];
            abort_if(array_diff_key($text, $translations) !== [], 422, 'Unvollständige Übersetzung.');
            $hashes = array_map(fn (string $leaf) => hash('sha256', $leaf), $text);
            abort_unless(($record['source_leaves'] ?? $hashes) === $hashes, 422, 'Veraltete Abschnitte müssen geprüft werden.');
            $snapshot[$field] = [
                'source' => $hash,
                'source_leaves' => $hashes,
                'translations' => $translations,
            ];
        }

        $this->store->publish($reference, $locale, $input['revision'], $snapshot);

        return $this->response(['published' => true]);
    }

    public function unpublish(string $reference, string $locale): JsonResponse
    {
        $this->authorizeLocale($locale);
        $this->store->unpublish($reference, $locale);

        return $this->response(['published' => false]);
    }

    private function source(string $reference, string $locale, string $field): string|array
    {
        $this->authorizeLocale($locale);

        return $this->editorial->source($reference, $field);
    }

    private function authorizeLocale(string $locale): void
    {
        abort_unless(User::current()?->isSuper(), 403);
        abort_unless(in_array($locale, $this->languages->targets(), true), 404);
    }

    private function fingerprint(string|array $source): string
    {
        return hash('sha256', json_encode($source, JSON_THROW_ON_ERROR));
    }

    private function response(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }
}
