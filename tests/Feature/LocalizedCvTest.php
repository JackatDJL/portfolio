<?php

namespace Tests\Feature;

use App\Support\CvProfileContentResolver;
use App\Support\CvViewModel;
use App\Support\I18n\EditorialFields;
use App\Support\I18n\FieldText;
use App\Support\I18n\TranslationStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Statamic\Facades\Entry;
use Tests\TestCase;

final class LocalizedCvTest extends TestCase
{
    public function test_root_and_profile_use_the_same_language_in_html_and_pdf_view_model(): void
    {
        $prefix = 'translated-cv-'.strtolower(Str::random(8));
        $template = Entry::make()->id((string) Str::uuid())->collection('cv_profile_templates')->slug($prefix.'-template')
            ->published(true)->data(['title' => 'English template', 'output_language' => 'en']);
        $template->save();
        $profile = Entry::make()->id((string) Str::uuid())->collection('cv_profiles')->slug($prefix)
            ->published(true)->data(['title' => 'English profile', 'content_template' => [$template->id()]]);
        $profile->save();
        $paths = storage_path('app/private/translations/test-'.Str::uuid().'.lock');
        $directory = storage_path('app/private/translations/test-'.Str::uuid());
        config([
            'content-sync.lock_path' => $paths,
            'portfolio-i18n.published_path' => $directory.'/approved',
            'portfolio-i18n.draft_path' => $directory.'/drafts',
        ]);

        $store = app(TranslationStore::class);
        $published = [];

        try {
            $resolver = app(CvProfileContentResolver::class);
            $values = $resolver->resolve();
            $entries = [...$values['experience'], ...Entry::query()->where('collection', 'education')->whereStatus('published')->get()];
            foreach (['projects', 'publications', 'milestones'] as $handle) {
                array_push($entries, ...$values['sections'][$handle]['value']);
            }

            $references = ['global--cv', ...array_map(fn ($entry) => 'entry--'.$entry->id(), $entries)];
            $editorial = app(EditorialFields::class);
            $fieldText = app(FieldText::class);
            foreach (array_unique($references) as $reference) {
                if ($store->published($reference, 'en') !== null) {
                    continue;
                }
                $snapshot = [];
                foreach ($editorial->fields($reference) as $field => $source) {
                    $snapshot[$field] = [
                        'source' => hash('sha256', json_encode($source, JSON_THROW_ON_ERROR)),
                        'translations' => array_map(fn () => 'English demonstration text', $fieldText->leaves($field, $source)),
                    ];
                }
                if ($snapshot) {
                    $store->publish($reference, 'en', $store->draft($reference, 'en')['revision'], $snapshot);
                    $published[] = $reference;
                }
            }

            $this->assertSame('en', Entry::find($profile->id())->value('output_language'));
            $template->set('output_language', 'ja')->save();
            $this->assertSame('en', $resolver->resolve($prefix)['language']);

            $model = app(CvViewModel::class)->make($prefix);
            $this->assertSame('en', $model['language']);
            $this->assertStringContainsString('Curriculum vitae', view('latex.cv', ['cv' => $model])->render());
            $this->get('/cv/'.$prefix)->assertOk()->assertHeader('Content-Language', 'en')
                ->assertSee('English profile')->assertSee('Experience');
            $this->get('/en/cv')->assertOk()->assertHeader('Content-Language', 'en')
                ->assertSee('English demonstration text')->assertSee('Education')
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->get('/en/cv?token=forbidden')->assertNotFound();
            $this->get('/cv')->assertOk()->assertHeader('Content-Language', 'de')->assertSee('Erfahrung');
        } finally {
            foreach ($published as $reference) {
                $store->unpublish($reference, 'en');
            }
            File::deleteDirectory($directory);
            File::delete($paths);
            $profile->delete();
            $template->delete();
        }
    }
}
