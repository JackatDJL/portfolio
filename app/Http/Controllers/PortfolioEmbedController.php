<?php

namespace App\Http\Controllers;

use App\Support\PortfolioEmbed;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PortfolioEmbedController
{
    public function __construct(private PortfolioEmbed $embed) {}

    public function index(Request $request): Response
    {
        return $this->output($request, $this->embed->render('portfolio', $this->embed->data()), 'text/html; charset=UTF-8');
    }

    public function header(Request $request, string $theme): Response
    {
        $data = $this->embed->data();
        unset($data['projects']);

        return $this->output($request, $this->embed->render('header-svg', $data + compact('theme')), 'image/svg+xml');
    }

    public function project(Request $request, string $slug, string $theme): Response
    {
        $data = $this->embed->data();
        $project = collect($data['projects'])->firstWhere('slug', $slug);
        abort_unless($project, 404);

        return $this->output(
            $request,
            $this->embed->render('project-svg', compact('theme', 'project') + ['lang' => $data['lang']]),
            'image/svg+xml',
        );
    }

    public function readme(Request $request): Response
    {
        return $this->output($request, $this->embed->markdown($this->embed->data()), 'text/plain; charset=UTF-8');
    }

    public function preview(): Response
    {
        abort_unless(auth()->user()?->can('access cp'), 403);
        $data = $this->embed->data();
        $url = $data['home'].'/embed/portfolio';
        $iframe = sprintf('<iframe src="%s" title="%s" width="100%%" height="760" loading="lazy" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" style="border:0"></iframe>',
            e($url), e(__('Portfolio-Embed')));

        return response()->view('embeds.control-panel', [
            'url' => $url,
            'iframe' => $iframe,
            'markdown' => $this->embed->markdown($data),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function output(Request $request, string $body, string $type): Response
    {
        $response = response($body)->withHeaders([
            'Content-Type' => $type,
            'Cache-Control' => 'public, no-cache',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; frame-ancestors *; base-uri 'none'; form-action 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ]);
        $response->setEtag(hash('sha256', $body));
        $response->isNotModified($request);

        return $response;
    }
}
