<?php

namespace Tests\Feature;

use App\Http\Middleware\AgentContentNegotiation;
use App\Support\AgentMarkdown;
use Illuminate\Http\Request;
use Statamic\Facades\Entry;
use Tests\TestCase;

class AgentReadinessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_homepage_negotiates_markdown_and_html_and_varies_by_accept(): void
    {
        $markdown = $this->withHeaders(['Accept' => 'text/markdown'])->get('/');

        $markdown->assertOk();
        $this->assertStringStartsWith('text/markdown', (string) $markdown->headers->get('Content-Type'));
        $this->assertStringContainsStringIgnoringCase('accept', (string) $markdown->headers->get('Vary'));
        $this->assertStringContainsString('# Jack Ruder', $markdown->getContent());
        $this->assertGreaterThan(20, strlen($markdown->getContent()));

        $html = $this->withHeaders(['Accept' => 'text/html'])->get('/');

        $html->assertOk();
        $this->assertStringStartsWith('text/html', (string) $html->headers->get('Content-Type'));
        $this->assertStringContainsStringIgnoringCase('accept', (string) $html->headers->get('Vary'));
        $this->assertStringContainsString('<!doctype html>', strtolower($html->getContent()));
        $this->assertStringContainsString('<title>Jack Ruder | Softwareentwicklung und Robotik</title>', $html->getContent());
        $this->assertStringContainsString('<meta name="keywords" content="Softwareentwicklung, Robotik', $html->getContent());
        $this->assertStringContainsString('"knowsAbout":["Softwareentwicklung","Robotik"', $html->getContent());

        $htmlPreferred = $this->withHeaders(['Accept' => 'text/markdown;q=0.5, text/html;q=1'])->get('/');
        $this->assertStringStartsWith('text/html', (string) $htmlPreferred->headers->get('Content-Type'));
    }

    public function test_missing_routes_keep_404_status_and_negotiate_a_markdown_error(): void
    {
        $path = '/__agent-readiness-missing-route';
        $markdown = $this->withHeaders(['Accept' => 'text/markdown'])->get($path);

        $markdown->assertNotFound();
        $this->assertStringStartsWith('text/markdown', (string) $markdown->headers->get('Content-Type'));
        $this->assertStringContainsStringIgnoringCase('accept', (string) $markdown->headers->get('Vary'));
        $this->assertGreaterThanOrEqual(20, strlen($markdown->getContent()));
        $this->assertStringContainsString('(/llms.txt)', $markdown->getContent());

        $html = $this->withHeaders(['Accept' => 'text/html'])->get($path);

        $html->assertNotFound();
        $this->assertStringStartsWith('text/html', (string) $html->headers->get('Content-Type'));
    }

    public function test_markdown_negotiation_uses_specific_accept_qualities_and_preserves_json_errors(): void
    {
        foreach ([
            '*/*;q=1, text/html;q=0.8, text/markdown;q=0.2' => 'text/html',
            '*/*;q=1, text/html;q=0.5, text/markdown;q=0.8' => 'text/markdown',
            'text/markdown;q=0, */*;q=1' => 'text/html',
            'text/markdown;q=0.5, text/html;q=0.5' => 'text/html',
        ] as $accept => $expectedType) {
            $response = $this->withHeaders(['Accept' => $accept])->get('/')->assertOk();
            $this->assertStringStartsWith($expectedType, (string) $response->headers->get('Content-Type'));
        }

        $apiRequest = Request::create('/api/__agent-readiness-missing-route', 'GET');
        $apiRequest->headers->set('Accept', 'text/markdown');
        $this->assertTrue(AgentMarkdown::shouldRenderJson($apiRequest));

        $existingJsonResponse = response()->json(['message' => 'Not found'], 404);
        $handledJsonResponse = app(AgentContentNegotiation::class)->handle($apiRequest, fn () => $existingJsonResponse);
        $this->assertSame($existingJsonResponse, $handledJsonResponse);
        $this->assertStringStartsWith('application/json', (string) $handledJsonResponse->headers->get('Content-Type'));

        $jsonRequest = Request::create('/__agent-readiness-missing-json-route', 'GET');
        $jsonRequest->headers->set('Accept', 'application/json, text/markdown;q=0.5');
        $this->assertTrue(AgentMarkdown::shouldRenderJson($jsonRequest));
        $this->assertFalse(AgentMarkdown::shouldRenderMarkdown($jsonRequest));
        $this->assertFalse(AgentMarkdown::shouldRenderMarkdown($apiRequest));
    }

    public function test_cv_title_keeps_its_route_specific_format(): void
    {
        $this->get('/cv')
            ->assertOk()
            ->assertSee('<title>Jack Ruder · Lebenslauf</title>', false);
    }

    public function test_about_contact_and_privacy_are_published_as_substantial_pages(): void
    {
        foreach (['/about' => 'Über Jack Ruder', '/contact' => 'jack@djl.foundation', '/privacy' => 'Technische Zugriffsdaten'] as $path => $expected) {
            $entry = Entry::findByUri($path);
            $this->assertNotNull($entry, "Expected a published page entry for {$path}.");
            $this->assertTrue($entry->published(), "Expected {$path} to be published.");

            $response = $this->get($path)->assertOk()->assertSee($expected);
            preg_match('/<main\b[^>]*>(.*?)<\/main>/is', $response->getContent(), $main);
            $this->assertNotEmpty($main[1] ?? null, "Expected {$path} to render page content inside main.");
            $text = html_entity_decode(strip_tags($main[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = preg_replace('/\s+/u', '', $text) ?? $text;
            $this->assertGreaterThanOrEqual(500, mb_strlen($text), "Expected {$path} to contain at least 500 characters of readable content.");

            if ($path === '/about') {
                $response->assertSee('href="/about"', false)
                    ->assertSee('href="/contact"', false)
                    ->assertSee('href="/privacy"', false);
            }

            if ($path === '/privacy') {
                $privacyText = html_entity_decode(strip_tags($response->getContent()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $privacyText = preg_replace('/\s+/u', ' ', $privacyText) ?? $privacyText;
                $this->assertStringContainsString('den Cloudflare-Datenschutzinformationen und in den Datenschutzinformationen von Hetzner', $privacyText);
            }
        }
    }

    public function test_machine_readable_documents_describe_agent_use_and_link_trust_pages(): void
    {
        $llms = $this->get('/llms.txt')->assertOk();
        $this->assertStringStartsWith('text/markdown', (string) $llms->headers->get('Content-Type'));
        $llmsContent = $llms->getContent();
        $this->assertStringStartsWith("# Jack Ruder\n\n> ", $llmsContent);
        $this->assertStringContainsString('## When to use this site', $llmsContent);
        $this->assertStringContainsString('Accept: text/markdown', $llmsContent);
        $inLinkSection = false;
        foreach (explode("\n", $llmsContent) as $line) {
            if (str_starts_with($line, '## ')) {
                $inLinkSection = true;

                continue;
            }
            if ($inLinkSection && trim($line) !== '') {
                $this->assertMatchesRegularExpression('/^- \[[^\]]+\]\(https:\/\/jack\.djl\.foundation[^)]*\): /', $line);
            }
        }
        foreach (['/about', '/contact', '/privacy'] as $path) {
            $this->assertStringContainsString($path, $llmsContent);
        }

        $full = $this->get('/llms-full.txt')->assertOk();
        $this->assertStringStartsWith('text/markdown', (string) $full->headers->get('Content-Type'));
        foreach (['/about', '/contact', '/privacy'] as $path) {
            $this->assertStringContainsString($path, $full->getContent());
        }

        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringStartsWith('application/xml', (string) $sitemap->headers->get('Content-Type'));
        $xml = simplexml_load_string($sitemap->getContent());
        $this->assertNotFalse($xml, 'Expected a valid XML sitemap.');
        $locations = [];
        $namespace = 'http://www.sitemaps.org/schemas/sitemap/0.9';
        foreach ($xml->children($namespace)->url as $url) {
            $locations[] = (string) $url->children($namespace)->loc;
        }
        foreach (['/about', '/contact', '/privacy'] as $path) {
            $this->assertContains('https://jack.djl.foundation'.$path, $locations);
        }
    }
}
