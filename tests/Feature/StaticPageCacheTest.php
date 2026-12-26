<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Statamic\Events\GlobalVariablesSaved;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\StaticCache;
use Tests\TestCase;

class StaticPageCacheTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        // Set before providers boot; .env may already have pinned the strategy for this process.
        $app->afterBootstrapping(LoadConfiguration::class, fn ($app) => $app['config']->set('statamic.static_caching.strategy', 'half'));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        StaticCache::flush();
    }

    public function test_anonymous_pages_are_cached_with_a_fresh_csrf_token(): void
    {
        $this->get('/projekte')->assertOk()->assertHeaderMissing('X-Statamic-Cache');
        $first = csrf_token();
        $this->assertCached('/projekte');

        session()->regenerateToken();
        $this->assertNotSame($first, csrf_token());
        $this->get('/projekte')->assertOk()
            ->assertSee('content="'.csrf_token().'"', false)
            ->assertDontSee($first, false);
    }

    public function test_cv_pages_and_return_context_are_never_cached(): void
    {
        foreach (['/cv', '/cv/jobmesse-26', '/projekte?cv_return=%2Fcv'] as $url) {
            $this->get($url)->assertOk();
            $this->assertCached($url, false);
        }
    }

    public function test_markdown_negotiation_still_wins_over_a_cached_homepage(): void
    {
        $this->get('/')->assertOk();
        $this->assertCached('/');

        $markdown = $this->get('/', ['Accept' => 'text/markdown'])->assertOk();
        $this->assertStringContainsString('text/markdown', $markdown->headers->get('Content-Type'));
        $html = $this->get('/', ['Accept' => 'text/html'])->assertOk();
        $this->assertStringContainsString('text/html', $html->headers->get('Content-Type'));
        $this->assertStringContainsString('Accept', implode(',', $html->headers->all('vary')));
    }

    public function test_saving_shared_content_flushes_every_cached_page(): void
    {
        $this->get('/projekte')->assertOk();
        $this->assertCached('/projekte');

        GlobalVariablesSaved::dispatch(GlobalSet::find('site')->inDefaultSite());

        $this->assertCached('/projekte', false);
    }

    private function assertCached(string $url, bool $expected = true): void
    {
        $this->assertSame($expected, StaticCache::driver()->hasCachedPage(
            \Illuminate\Http\Request::create(url($url)),
        ), $url);
    }
}
