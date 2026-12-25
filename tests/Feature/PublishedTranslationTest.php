<?php

namespace Tests\Feature;

use App\Support\I18n\TranslationStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Tests\TestCase;

final class PublishedTranslationTest extends TestCase
{
    public function test_project_urls_require_current_publications_and_keep_each_language_separate(): void
    {
        $entry = Entry::make()->id((string) Str::uuid())->collection('projects')->slug('translation-test-'.Str::random(8))
            ->published(true)->data(['title' => 'Deutscher Projekttitel']);
        $entry->save();
        $path = $entry->uri();
        $reference = 'entry--'.$entry->id();
        $settings = GlobalSet::find('languages')->inDefaultSite();
        $original = File::get($settings->path());
        $settings->set('targets', ['en', 'ja'])->save();
        config(['content-sync.lock_path' => storage_path('app/private/translations/test-'.Str::uuid().'.lock')]);
        $store = app(TranslationStore::class);
        config(['app.debug' => false]);

        try {
            $english = '/en'.$path;
            $japanese = '/ja'.$path;
            $this->get($english)->assertNotFound();
            $this->get($japanese)->assertNotFound();

            $fingerprint = hash('sha256', json_encode('Deutscher Projekttitel', JSON_THROW_ON_ERROR));
            foreach (['en' => 'English project title', 'ja' => '日本語のプロジェクト名'] as $locale => $title) {
                $store->publish($reference, $locale, '', ['title' => [
                    'source' => $fingerprint,
                    'translations' => ['text' => $title],
                ]]);
            }

            $deResponse = $this->get($path)->assertOk()->assertHeader('Content-Language', 'de')
                ->assertSee('Deutscher Projekttitel')->assertSee('hreflang="en"', false)
                ->assertDontSee('name="csrf-token"', false);
            $this->assertStringContainsString('must-revalidate', $deResponse->headers->get('Cache-Control'));
            $this->get($path, ['If-None-Match' => $deResponse->headers->get('ETag')])->assertStatus(304);
            $enResponse = $this->get($english)->assertOk()->assertHeader('Content-Language', 'en')
                ->assertSee('English project title')->assertDontSee('Deutscher Projekttitel')->assertSee('lang="en"', false);
            $jaResponse = $this->get($japanese)->assertOk()->assertHeader('Content-Language', 'ja')
                ->assertSee('日本語のプロジェクト名')->assertDontSee('English project title')->assertSee('lang="ja"', false);
            $this->get('/en/projekte')->assertOk()->assertHeader('Content-Language', 'en')
                ->assertSee('English project title')->assertDontSee('Deutscher Projekttitel')
                ->assertSee('href="'.$english.'"', false);
            $this->get('/en/blog')->assertOk()->assertHeader('Content-Language', 'en');
            $this->get('/ja/publikationen')->assertOk()->assertHeader('Content-Language', 'ja');
            $this->get('/ja/projekte')->assertOk()->assertSee('日本語のプロジェクト名')
                ->assertDontSee('English project title');
            $this->assertStringContainsString('must-revalidate', $enResponse->headers->get('Cache-Control'));
            $this->assertNotSame($enResponse->headers->get('ETag'), $jaResponse->headers->get('ETag'));
            $this->get($english, ['If-None-Match' => $enResponse->headers->get('ETag')])->assertStatus(304);
            $this->get($english, ['Authorization' => 'Bearer fixture'])->assertHeader('Cache-Control', 'no-store, private');
            $this->get('/sitemap.xml')->assertOk()->assertSee($english)->assertSee($japanese);

            $store->publish($reference, 'en', $store->draft($reference, 'en')['revision'], ['title' => [
                'source' => $fingerprint,
                'translations' => ['text' => 'Updated English title'],
            ]]);
            $updated = $this->get($english, ['If-None-Match' => $enResponse->headers->get('ETag')])
                ->assertOk()->assertSee('Updated English title')->assertDontSee('English project title');
            $this->assertNotSame($enResponse->headers->get('ETag'), $updated->headers->get('ETag'));
            $this->get($japanese, ['If-None-Match' => $jaResponse->headers->get('ETag')])->assertStatus(304);

            $store->unpublish($reference, 'ja');
            $this->get($japanese, ['If-None-Match' => $jaResponse->headers->get('ETag')])->assertNotFound();

            $entry->set('title', 'Geänderter Projekttitel')->save();
            $this->get($english)->assertNotFound();
            $this->get('/sitemap.xml')->assertOk()->assertDontSee($english);
        } finally {
            $store->unpublish($reference, 'en');
            $store->unpublish($reference, 'ja');
            File::replace($settings->path(), $original, 0644);
            File::delete(config('content-sync.lock_path'));
            $entry->delete();
        }
    }
    public function test_landing_pages_require_approved_globals(): void
    {
        $path = storage_path('app/private/translations/test-'.Str::uuid());
        config(['portfolio-i18n.published_path' => $path, 'content-sync.lock_path' => $path.'/sync.lock']);
        $store = app(TranslationStore::class);
        $editorial = app(\App\Support\I18n\EditorialFields::class);
        $text = app(\App\Support\I18n\FieldText::class);

        try {
            $this->get('/en')->assertNotFound();
            $this->get('/en/aktuell')->assertNotFound();
            foreach (['now', 'home'] as $handle) {
                $fields = [];
                foreach ($editorial->fields('global--'.$handle) as $field => $source) {
                    $fields[$field] = [
                        'source' => hash('sha256', json_encode($source, JSON_THROW_ON_ERROR)),
                        'translations' => array_map(fn () => 'English '.$handle.' fixture', $text->leaves($field, $source)),
                    ];
                }
                $store->publish('global--'.$handle, 'en', $store->draft('global--'.$handle, 'en')['revision'], $fields);
            }

            $this->get('/en')->assertOk()->assertHeader('Content-Language', 'en')
                ->assertSee('English home fixture')->assertSee('English now fixture');
            $this->get('/en/aktuell')->assertOk()->assertSee('English now fixture');
            $this->get('/sitemap.xml')->assertOk()->assertSee('/en/aktuell');
        } finally {
            File::deleteDirectory($path);
        }
    }
}
