<?php

namespace App\Http\Controllers;

use App\Support\I18n\CvLocale;
use App\Support\I18n\Languages;
use App\Support\I18n\LocalizedLanding;
use App\Support\I18n\PublishedTranslations;
use App\Support\SearchPath;
use Illuminate\Http\Response;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;

class SearchDocumentsController extends Controller
{
    private const PUBLIC_COLLECTIONS = ['pages', 'projects', 'posts', 'publications', 'education', 'experience'];

    /** Returns an XML sitemap of published, indexable routes and collection entries. */
    public function sitemap(PublishedTranslations $translations): Response
    {
        $baseUrl = $this->baseUrl();
        $globals = GlobalSet::findByHandle('search_agent_optimization')?->inDefaultSite();
        $noindexRoutes = SearchPath::normalizeList($globals?->get('noindex_routes') ?? []);
        $paths = collect(['/projekte', '/blog', '/publikationen', '/aktuell', '/cv'])
            ->reject(fn ($path) => in_array($path, $noindexRoutes, true))
            ->values()
            ->all();

        foreach (array_keys(LocalizedIndexController::INDEXES) as $index) {
            if (in_array('/'.$index, $noindexRoutes, true)) {
                continue;
            }

            foreach (app(Languages::class)->targets() as $locale) {
                $path = '/'.$locale.'/'.$index;
                if (! in_array($path, $noindexRoutes, true)) {
                    $paths[] = $path;
                }
            }
        }

        foreach (array_keys(LocalizedLanding::ROUTES) as $index) {
            if (in_array('/'.$index, $noindexRoutes, true)) {
                continue;
            }

            foreach (app(Languages::class)->targets() as $locale) {
                $path = '/'.$locale.($index === '' ? '' : '/'.$index);
                if (! in_array($path, $noindexRoutes, true) && app(LocalizedLanding::class)->available($index, $locale)) {
                    $paths[] = $path;
                }
            }
        }

        foreach (self::PUBLIC_COLLECTIONS as $collection) {
            foreach (Entry::query()->where('collection', $collection)->get() as $entry) {
                $path = SearchPath::normalize($entry->url());

                if ($entry->status() !== 'published'
                    || ! $path
                    || filter_var($entry->value('noindex') ?? false, FILTER_VALIDATE_BOOLEAN)
                    || in_array($path, $noindexRoutes, true)
                    || $entry->value('project_status') === 'confidential') {
                    continue;
                }

                $paths[] = $path;
                foreach ($translations->alternates($entry) as $alternate) {
                    if (! in_array($alternate, $noindexRoutes, true)) {
                        $paths[] = $alternate;
                    }
                }
            }
        }

        if (! in_array('/cv', $noindexRoutes, true)) {
            foreach (CvLocale::publicAlternates() as $alternate) {
                if (! in_array($alternate, $noindexRoutes, true)) {
                    $paths[] = $alternate;
                }
            }
        }

        $writer = new \XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('urlset');
        $writer->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach (array_unique($paths) as $path) {
            $writer->startElement('url');
            $writer->writeElement('loc', $baseUrl.'/'.ltrim($path, '/'));
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return response($writer->outputMemory(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, no-cache',
        ]);
    }

    /** Serves the short, globally configured Markdown guide for language models. */
    public function llms(): Response
    {
        return $this->markdown('llms');
    }

    /** Serves the full, globally configured Markdown guide for language models. */
    public function llmsFull(): Response
    {
        return $this->markdown('llms_full');
    }

    /** Serves a configured Markdown field and expands relative links to absolute URLs. */
    private function markdown(string $field): Response
    {
        $globals = GlobalSet::findByHandle('search_agent_optimization')?->inDefaultSite();
        $markdown = trim((string) $globals?->get($field));
        abort_if($markdown === '', 404);

        $baseUrl = $this->baseUrl();
        $markdown = preg_replace_callback('~(\]\()([^\s)]+)(\s+(?:"[^"]*"|\'[^\']*\'))?(\))~u', function (array $match) use ($baseUrl): string {
            $target = $match[2];

            if (preg_match('~^(?:[a-z][a-z0-9+.-]*:|//|#)~i', $target)) {
                return $match[0];
            }

            $path = str_starts_with($target, '/') ? $target : '/'.$target;

            return $match[1].$baseUrl.$path.($match[3] ?? '').$match[4];
        }, $markdown) ?? $markdown;

        return response($markdown."\n", 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /** Resolves the canonical website base URL from globals or the application config. */
    private function baseUrl(): string
    {
        $globals = GlobalSet::findByHandle('site')?->inDefaultSite();

        return rtrim((string) ($globals?->get('website_url') ?: config('app.url')), '/');
    }
}
