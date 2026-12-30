<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;

final class PortfolioEmbed
{
    public function data(): array
    {
        $site = Site::current();
        $identity = GlobalSet::findByHandle('site')?->in($site->handle());
        $home = rtrim($site->absoluteUrl(), '/');
        $links = SocialLinks::normalize(array_merge([
            ['label' => 'GitHub', 'url' => $identity?->get('github_url')],
            ['label' => 'Codeberg', 'url' => $identity?->get('codeberg_url')],
        ], $identity?->get('social_links') ?? []));

        $projects = Entry::query()->where('collection', 'projects')->where('site', $site->handle())->get()
            ->filter(fn ($entry) => $entry->status() === 'published'
                && $entry->value('project_status') !== 'confidential'
                && $entry->value('embed_enabled') === true
                && filled($entry->url()))
            ->map(function ($entry) {
                $accent = (string) $entry->value('embed_accent');
                $visual = $entry->value('embed_visual');
                $repository = (string) $entry->value('embed_repository');

                return [
                    'slug' => $entry->slug(),
                    'title' => (string) $entry->value('title'),
                    'description' => $this->plain($entry->value('embed_summary') ?: $entry->value('summary')),
                    'order' => (int) $entry->value('embed_order'),
                    'wide' => $entry->value('embed_size') === 'wide',
                    'accent' => preg_match('/^#[a-f0-9]{6}$/iD', $accent) ? $accent : '#5adbbd',
                    'visual' => in_array($visual, ['prtop', 'prex', 'ai-ctx'], true) ? $visual : 'image',
                    'image' => $this->image($entry->value('embed_image') ?: $entry->value('cover')),
                    'technology' => implode(' · ', array_slice((array) $entry->value('used_technologies'), 0, 3)),
                    'repository' => preg_match('#^https://github\.com/[a-z\d][a-z\d-]*/[a-z\d_.-]+/?$#iD', $repository)
                        ? $repository : null,
                    'url' => $entry->absoluteUrl(),
                ];
            })
            ->sortBy(['order', 'slug'])->values()->all();

        return [
            'lang' => $site->lang(),
            'home' => $home,
            'name' => (string) $identity?->get('name'),
            'bio' => $this->plain($identity?->get('short_bio')),
            'portrait' => $this->image($identity?->get('profile_image')),
            'links' => $links,
            'projects' => $projects,
        ];
    }

    private function plain(mixed $value): string
    {
        return Str::squish(strip_tags((string) $value));
    }

    private function image(mixed $path): ?array
    {
        $path = is_array($path) ? reset($path) : $path;
        if (! is_string($path) || ! preg_match('/\.(png|jpe?g|webp)$/iD', $path, $extension)) {
            return null;
        }

        $root = public_path('assets');
        $file = realpath($root.'/'.$path);
        if (! $file || ! str_starts_with($file, $root.'/') || ! is_file($file)) {
            return null;
        }

        return [
            'file' => $file,
            'mime' => match (strtolower($extension[1])) {
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                default => 'image/png',
            },
            'version' => hash_file('sha256', $file),
        ];
    }

    public static function imageData(?array $image): ?string
    {
        if (! $image) {
            return null;
        }

        return Cache::remember('portfolio-embed:image:v1:'.$image['version'], now()->addHour(), function () use ($image) {
            $bytes = file_get_contents($image['file']);
            $source = @imagecreatefromstring($bytes);
            if ($source && (imagesx($source) > 960 || imagesy($source) > 540)) {
                $scale = min(960 / imagesx($source), 540 / imagesy($source));
                $resized = imagescale($source, max(1, (int) (imagesx($source) * $scale)));
                if ($resized) {
                    ob_start();
                    imagejpeg($resized, null, 86);

                    return 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
                }
            }

            return 'data:'.$image['mime'].';base64,'.base64_encode($bytes);
        });
    }

    public function render(string $view, array $data): string
    {
        // Resolve publication and asset state before each cache lookup. Old versions
        // cannot be addressed via a public URL and expire from the store naturally.
        $key = 'portfolio-embed:v1:'.hash('sha256', serialize([$view, $data, $this->viewVersion()]));

        return Cache::remember($key, now()->addHour(), fn () => view('embeds.'.$view, $data)->render());
    }

    private function viewVersion(): array
    {
        $templates = glob(resource_path('views/embeds/*.blade.php'));

        return array_map('filemtime', [__FILE__, ...$templates]);
    }

    public function markdown(array $data): string
    {
        $cards = [['slug' => 'header', 'url' => $data['home'], 'alt' => $data['name'].' — '.$data['bio']]];
        foreach ($data['projects'] as $project) {
            $cards[] = [
                'slug' => 'project/'.$project['slug'],
                'url' => $project['url'],
                'alt' => trim($project['title'].' — '.$project['description']),
            ];
        }

        $escape = fn (string $text) => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $blocks = [];
        foreach ($cards as $card) {
            $image = $escape($data['home'].'/embed/portfolio/'.$card['slug']);
            $url = $escape($card['url']);
            $alt = $escape($card['alt']);
            $blocks[] = <<<HTML
<a href="$url">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="$image/dark.svg">
    <img alt="$alt" src="$image/light.svg">
  </picture>
</a>
HTML;
        }

        return implode("\n\n", $blocks)."\n";
    }

    public static function palette(string $theme): array
    {
        return $theme === 'dark'
            ? ['#101a15', '#f5faf6', '#aab6ae', '#27372e']
            : ['#f3f7f2', '#060f03', '#474c46', '#ccd7ce'];
    }

    public static function svgLines(string $text, int $columns): array
    {
        return explode("\n", Str::wordWrap($text, $columns, "\n", true));
    }
}
