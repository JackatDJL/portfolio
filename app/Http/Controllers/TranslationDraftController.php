<?php

namespace App\Http\Controllers;

use App\Support\I18n\FieldText;
use App\Support\I18n\EditorialFields;
use App\Support\I18n\Languages;
use App\Support\I18n\OpenRouterTranslation;
use App\Support\I18n\TranslationStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;
use Statamic\Facades\User;

final class TranslationDraftController
{
    public function __invoke(
        Request $request,
        Languages $languages,
        EditorialFields $editorial,
        FieldText $fieldText,
        TranslationStore $store,
        OpenRouterTranslation $provider,
    ): JsonResponse {
        abort_unless(User::current()?->isSuper(), 403);
        $input = $request->validate([
            'reference' => ['required', 'string', 'regex:/^(entry|global)--[a-z0-9_-]+$/D', 'max:150'],
            'field' => ['required', 'string', 'max:100'],
            'locale' => ['required', Rule::in($languages->targets())],
        ]);
        ['reference' => $reference, 'field' => $field, 'locale' => $locale] = $input;
        $source = $editorial->source($reference, $field);
        $draft = $store->draft($reference, $locale);
        $publication = $store->publishedFingerprint($reference, $locale);
        $published = $store->published($reference, $locale) ?? [];
        abort_if(! empty($draft['fields'][$field]['translations']) || ! empty($published[$field]['translations']), 409, 'Für dieses Feld gibt es bereits eine Übersetzung.');

        $text = $fieldText->leaves($field, $source);
        abort_if($text === [] || trim(implode('', $text)) === '', 422, 'Das Quellfeld ist leer.');
        abort_if(strlen(implode('', $text)) > 25000, 422, 'Das Quellfeld ist zu lang.');

        try {
            $translated = $provider->translate($text, $locale);
        } catch (RuntimeException) {
            return response()->json(['message' => 'OpenRouter konnte das Feld nicht übersetzen. Bitte Konfiguration prüfen oder erneut versuchen.'], 502)
                ->header('Cache-Control', 'private, no-store');
        }

        abort_if($source !== $editorial->source($reference, $field), 409, 'Das Quellfeld wurde geändert.');
        $fields = $draft['fields'];
        $fields[$field] = [
            'source' => hash('sha256', json_encode($source, JSON_THROW_ON_ERROR)),
            'source_leaves' => array_map(fn (string $leaf) => hash('sha256', $leaf), $text),
            'translations' => $translated,
            'value' => $fieldText->apply($field, $source, $translated),
        ];

        return response()->json($store->saveDraft($reference, $locale, $draft['revision'], $fields, $publication))
            ->header('Cache-Control', 'private, no-store');
    }
}
