<?php

namespace App\Support\I18n;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Statamic\Facades\StaticCache;

final class TranslationStore
{
    /** @return array{revision: string, fields: array} */
    public function draft(string $reference, string $locale): array
    {
        $path = $this->draftPath($reference, $locale);

        return $this->read($path) ?? ['revision' => '', 'fields' => []];
    }

    /** Compare against the revision seen by the editor before replacing a draft. */
    public function saveDraft(string $reference, string $locale, string $expectedRevision, array $fields, ?string $observedPublication = null, bool $adoptPublication = false): array
    {
        return $this->locked(function () use ($reference, $locale, $expectedRevision, $fields, $observedPublication, $adoptPublication) {
            $this->requireRevision($reference, $locale, $expectedRevision);
            $previous = $this->draft($reference, $locale);
            $currentPublication = $this->publishedFingerprint($reference, $locale);
            abort_if($observedPublication !== null && ! hash_equals($currentPublication, $observedPublication), 409,
                'Die veröffentlichte Übersetzung wurde zwischenzeitlich geändert.');
            $draft = [
                'revision' => (string) Str::uuid(),
                'published_base' => $adoptPublication ? $currentPublication : ($previous['published_base'] ?? $currentPublication),
                'fields' => $fields,
            ];
            $this->write($this->draftPath($reference, $locale), $draft, private: true);

            return $draft;
        });
    }

    /**
     * The caller must authorize publishing and validate the field allowlist and source
     * fingerprints before passing an approved snapshot here.
     */
    public function publish(string $reference, string $locale, string $expectedRevision, array $approvedFields): void
    {
        $this->locked(function () use ($reference, $locale, $expectedRevision, $approvedFields) {
            $this->requireRevision($reference, $locale, $expectedRevision);
            $draft = $this->draft($reference, $locale);
            if ($draft['revision'] !== '') {
                $base = $draft['published_base'] ?? $this->fingerprint(null);
                abort_unless(hash_equals($base, $this->publishedFingerprint($reference, $locale)), 409,
                    'Die veröffentlichte Übersetzung wurde zwischenzeitlich geändert.');
            }
            $this->write($this->publishedPath($reference, $locale), ['fields' => $approvedFields]);
            if ($draft['revision'] !== '') {
                $draft['published_base'] = $this->fingerprint($approvedFields);
                $this->write($this->draftPath($reference, $locale), $draft, private: true);
            }
            StaticCache::flush();
        });
    }

    public function unpublish(string $reference, string $locale): void
    {
        $this->locked(function () use ($reference, $locale) {
            $draft = $this->draft($reference, $locale);
            if ($draft['revision'] !== '') {
                $draft['revision'] = (string) Str::uuid();
                $draft['published_base'] = $this->fingerprint(null);
                $this->write($this->draftPath($reference, $locale), $draft, private: true);
            }
            $path = $this->publishedPath($reference, $locale);
            if (is_file($path) && ! unlink($path)) {
                throw new RuntimeException('Could not remove the published translation.');
            }
            StaticCache::flush();
        });
    }

    public function published(string $reference, string $locale): ?array
    {
        $path = $this->publishedPath($reference, $locale);
        clearstatcache(true, $path);

        return is_file($path) && ! is_link($path) ? TranslationSnapshot::decode(File::get($path)) : null;
    }

    public function publishedFingerprint(string $reference, string $locale): string
    {
        return $this->fingerprint($this->published($reference, $locale));
    }

    private function fingerprint(?array $fields): string
    {
        return hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    private function requireRevision(string $reference, string $locale, string $expected): void
    {
        abort_unless($this->draft($reference, $locale)['revision'] === $expected, 409, 'Die Übersetzung wurde zwischenzeitlich geändert.');
    }

    private function draftPath(string $reference, string $locale): string
    {
        return rtrim(config('portfolio-i18n.draft_path', storage_path('app/private/translations')), '/').'/'.$this->filename($reference, $locale);
    }

    private function publishedPath(string $reference, string $locale): string
    {
        return rtrim(config('portfolio-i18n.published_path'), '/').'/'.$this->filename($reference, $locale);
    }

    private function filename(string $reference, string $locale): string
    {
        if (! preg_match('/^(entry|global)--[a-z0-9_-]+$/D', $reference)
            || ! preg_match('/^[a-z]{2,3}$/D', $locale)
            || $locale === Languages::SOURCE) {
            throw new InvalidArgumentException('Invalid translation reference or locale.');
        }

        return $reference.'.'.$locale.'.json';
    }

    private function read(string $path): ?array
    {
        clearstatcache(true, $path);
        if (! is_file($path)) {
            return null;
        }

        return json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
    }

    private function write(string $path, array $payload, bool $private = false): void
    {
        File::ensureDirectoryExists(dirname($path), $private ? 0700 : 0755);
        File::replace(
            $path,
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n",
            $private ? 0600 : 0644,
        );
    }

    private function locked(callable $operation): mixed
    {
        // Use the same lock as PortfolioContentSync to preserve its pinned Git snapshot.
        $path = config('content-sync.lock_path');
        File::ensureDirectoryExists(dirname($path));
        $lock = fopen($path, 'c');
        if ($lock === false) {
            throw new RuntimeException('Could not open the content sync lock.');
        }

        try {
            abort_unless(flock($lock, LOCK_EX | LOCK_NB), 423, 'Der Inhaltsabgleich läuft. Bitte erneut versuchen.');

            return $operation();
        } finally {
            fclose($lock);
        }
    }
}
