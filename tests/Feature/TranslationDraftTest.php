<?php

namespace Tests\Feature;

use App\Support\I18n\Languages;
use App\Support\I18n\TranslationStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\User;
use Tests\TestCase;

final class TranslationDraftTest extends TestCase
{
    public function test_japanese_can_be_selected_and_reloaded_through_the_native_globals_controller(): void
    {
        $settings = GlobalSet::find('languages')->inDefaultSite();
        $path = $settings->path();
        $original = File::get($path);
        $this->actingAs(User::make()->id('language-test')->email('i18n@example.invalid')->makeSuper());

        try {
            $this->getJson(cp_route('globals.variables.edit', 'languages'))->assertOk()
                ->assertJsonFragment(['value' => 'ja', 'label' => 'Japanisch']);
            $this->patchJson(cp_route('globals.variables.update', 'languages'), ['targets' => ['en', 'ja']])
                ->assertOk()->assertJsonPath('saved', true);
            $this->assertSame(['en', 'ja'], app(Languages::class)->targets());
            $this->getJson(cp_route('globals.variables.edit', 'languages'))->assertOk()
                ->assertJsonPath('values.targets', ['en', 'ja']);
            $this->patchJson(cp_route('globals.variables.update', 'languages'), ['targets' => ['en', 'invalid']])
                ->assertUnprocessable();
        } finally {
            File::replace($path, $original, 0644);
        }
    }

    public function test_provider_failure_does_not_save_and_retry_creates_a_private_draft_once(): void
    {
        $entry = Entry::make()->id((string) Str::uuid())->collection('posts')->slug('translation-test-'.Str::random(8))
            ->date(now())->published(true)->data(['title' => 'Ein Titel']);
        $entry->save();
        $settings = GlobalSet::find('ai')->inDefaultSite();
        $settingsPath = $settings->path();
        $previousSettings = File::get($settingsPath);
        $settings->set('model', 'test/translation')->save();
        config([
            'content-sync.lock_path' => storage_path('app/private/translations/test-'.Str::uuid().'.lock'),
            'portfolio-i18n.openrouter_key' => 'stub-key',
            'portfolio-i18n.openrouter_models' => ['test/translation'],
        ]);
        $reference = 'entry--'.$entry->id();
        $draftPath = storage_path('app/private/translations/'.$reference.'.en.json');
        $publishedPath = base_path('content/translations/'.$reference.'.en.json');

        try {
            Http::preventStrayRequests();
            Http::fake(['https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->pushStatus(503)
                ->push(['choices' => [[
                    'finish_reason' => 'stop',
                    'message' => ['content' => '{"translations":["A title"]}'],
                ]]])]);

            $this->actingAs(User::make()->id('translation-test')->email('i18n@example.invalid')->makeSuper());
            $input = ['reference' => $reference, 'locale' => 'en', 'field' => 'title'];
            $url = cp_route('translations.draft');

            $this->postJson($url, $input)->assertStatus(502);
            $this->assertFileDoesNotExist($draftPath);
            $created = $this->postJson($url, $input)->assertOk()->assertJsonPath('fields.title.value', 'A title');
            $this->assertFileExists($draftPath);
            $this->assertNull(app(TranslationStore::class)->published($reference, 'en'));
            $this->postJson($url, $input)->assertConflict();
            Http::assertSentCount(2);
            $publicationUrl = cp_route('translations.publish', [$reference, 'en']);
            $this->postJson($publicationUrl, ['revision' => $created->json('revision')])
                ->assertOk()->assertJsonPath('published', true);
            $this->assertFileExists($publishedPath);
            $this->assertSame('A title', app(TranslationStore::class)->published($reference, 'en')['title']['translations']['text']);
            $this->assertStringNotContainsString('Ein Titel', File::get($publishedPath));
            $this->deleteJson($publicationUrl)->assertOk()->assertJsonPath('published', false);
            $this->assertFileDoesNotExist($publishedPath);
            $this->postJson($publicationUrl, ['revision' => $created->json('revision')])->assertConflict();
            $this->assertFileDoesNotExist($publishedPath);
            $store = app(TranslationStore::class);
            $freshDraft = $store->draft($reference, 'en');
            $imported = ['fields' => ['title' => [
                'source' => $freshDraft['fields']['title']['source'],
                'translations' => ['text' => 'New Git translation'],
            ]]];
            File::replace($publishedPath, json_encode($imported, JSON_THROW_ON_ERROR), 0644);
            $this->postJson($publicationUrl, ['revision' => $freshDraft['revision']])->assertConflict();
            $this->assertSame('New Git translation', $store->published($reference, 'en')['title']['translations']['text']);
            $fieldUrl = cp_route('translations.show', [$reference, 'en', 'title']);
            $state = $this->getJson($fieldUrl)->assertOk()->assertJsonPath('publication_changed', true);
            $rebased = $this->patchJson($fieldUrl, [
                'revision' => $freshDraft['revision'],
                'source' => $state->json('fingerprint'),
                'publication' => $state->json('publication'),
                'adopt_publication' => true,
                'translations' => ['text' => 'Reviewed draft'],
            ])->assertOk();
            $this->getJson($fieldUrl)->assertJsonPath('publication_changed', false);
            $this->assertSame('New Git translation', $store->published($reference, 'en')['title']['translations']['text']);
            $this->postJson($publicationUrl, ['revision' => $rebased->json('revision')])->assertOk();
            $this->assertSame('Reviewed draft', $store->published($reference, 'en')['title']['translations']['text']);
            $this->assertSame('Ein Titel', Entry::find($entry->id())->value('title'));
        } finally {
            $entry->delete();
            File::replace($settingsPath, $previousSettings, 0644);
            File::delete(config('content-sync.lock_path'));
            File::delete([$draftPath, $publishedPath]);
        }
    }
}
