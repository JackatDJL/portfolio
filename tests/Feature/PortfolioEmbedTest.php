<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Statamic\Facades\User;
use Tests\TestCase;

class PortfolioEmbedTest extends TestCase
{
    public function test_embed_is_framable_and_uses_only_selected_portfolio_projects(): void
    {
        $response = $this->get('/embed/portfolio')->assertOk()
            ->assertHeaderMissing('X-Frame-Options')
            ->assertHeaderMissing('Set-Cookie')
            ->assertSeeInOrder(['prtop', 'Previewmanager Extended', 'ai-ctx'])
            ->assertDontSee('/projekte/atheblues', false);
        $this->assertStringContainsString('frame-ancestors *', $response->headers->get('Content-Security-Policy'));
    }

    public function test_svg_is_self_contained_and_supports_revalidation(): void
    {
        $path = '/embed/portfolio/project/prtop/dark.svg';
        $response = $this->get($path)->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertSee('prefers-reduced-motion', false);

        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($response->getContent(), LIBXML_NONET));
        $xpath = new DOMXPath($document);
        $this->assertSame(0, $xpath->query('//*[local-name()="script" or local-name()="foreignObject"]')->length);
        foreach ($xpath->query('//@href') as $href) {
            $this->assertStringStartsWith('data:image/', $href->nodeValue);
        }

        $this->get($path, ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
        $this->get('/embed/portfolio/project/atheblues/light.svg')->assertNotFound()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_readme_links_each_project_and_cp_preview_requires_login(): void
    {
        $this->get('/embed/portfolio/readme.md')->assertOk()
            ->assertSeeInOrder(['/projekte/prtop', '/projekte/prex', '/projekte/ai-ctx'], false)
            ->assertSee('/embed/portfolio/project/prtop/dark.svg', false)
            ->assertDontSee('/projekte/atheblues', false);

        $this->get('/cp/portfolio-embed')->assertRedirect();
        $this->actingAs(User::make()->id('embed-cp-test')->email('embed-cp@example.invalid')->makeSuper());
        $this->get('/cp/portfolio-embed')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertSee('Iframe-Code')
            ->assertSee('JackatDJL/JackatDJL');
    }
}
