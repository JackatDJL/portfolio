<?php

namespace App\Support;

use App\Support\I18n\CvLocale;
use Illuminate\Support\Carbon;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\GlobalSet;

final class CvViewModel
{
    public function __construct(private readonly CvProfileContentResolver $resolver) {}

    public function make(?string $profileSlug = null, bool $authorized = false, ?string $capabilityToken = null, ?array $resolved = null, ?string $locale = null): array
    {
        $resolved ??= $this->resolver->resolve($profileSlug, locale: $locale);
        $identity = $resolved['public_identity'];
        $profile = $resolved['profile'];
        $language = $resolved['language'] ?? 'de';
        $canonicalUrl = rtrim((string) config('cv.canonical_base_url'), '/')
            .(! $profile && $language !== 'de' ? '/'.$language : '').'/cv'.($profile && ! empty($profile['slug']) ? '/'.$profile['slug'] : '');
        $interactiveUrl = $canonicalUrl.($authorized && $capabilityToken ? '#cv='.$capabilityToken : '');
        $private = $authorized ? CvPrivateData::reveal(GlobalSet::find('cv')->inDefaultSite()) : [];

        $model = [
            'language' => $language,
            'name' => $identity['name'],
            'location' => $identity['location'],
            'profile' => $profile,
            'template' => $resolved['template'],
            'accent' => '#'.strtolower(Latex::normalizeHexColor((string) ($resolved['application_accent'] ?? $profile['accent'] ?? '#5adbbd'))),
            'canonical_url' => $canonicalUrl,
            'interactive_url' => $interactiveUrl,
            'photo' => $this->assetPath($identity['profile_image_path']),
            'contact' => [
                'public_email' => $identity['email'],
                'email' => $private['private_email'] ?? null,
                'phone' => $private['phone'] ?? null,
                'address' => $this->address($private),
                'website' => $identity['website'],
                'github' => $identity['github_url'],
                'codeberg' => $identity['codeberg_url'],
                'social_links' => $identity['social_links'],
            ],
            'about' => $this->plainText($resolved['sections']['about']['value']),
            'knowledge' => (array) $resolved['sections']['knowledge']['value'],
            'soft_skills' => (array) $resolved['sections']['soft_skills']['value'],
            'additional_experience' => $this->entryReferences($resolved['additional_experience'] ?? [], locale: $language),
            'experience' => $this->entryReferences($resolved['experience'] ?? [], locale: $language),
            'internship_mode' => (bool) ($resolved['internship_mode'] ?? false),
            'education' => isset($resolved['selected_education'])
                ? $this->entryReferences($resolved['selected_education'], locale: $language)
                : $this->collection('education', $language),
            'projects' => $this->entryReferences($resolved['sections']['projects']['value'], (bool) ($resolved['internship_mode'] ?? false), $language),
            'publications' => $this->entryReferences($resolved['sections']['publications']['value'], locale: $language),
            'milestones' => $this->milestones($resolved['sections']['milestones']['value']),
            'print' => $resolved['print'],
        ];
        foreach (['experience', 'education', 'projects', 'publications', 'additional_experience'] as $section) {
            foreach ($model[$section] as &$item) {
                $item['url'] = CvNavigation::detailUrl($item['url'], '/cv'.(! empty($profile['slug']) ? '/'.$profile['slug'] : ''));
            }
            unset($item);
        }

        return $model;
    }

    public function forApplication(\Statamic\Contracts\Entries\Entry $application, ?array $signatureSource = null, bool $permanentLink = false): array
    {
        // Corrupt configured private data must stop the export, never become public masks.
        $private = CvPrivateData::reveal(GlobalSet::find('cv')->inDefaultSite(), strict: true);
        $resolved = $this->resolver->resolveForApplication($application);
        $cv = $this->make(null, true, null, $resolved);
        // Legacy CV profile accents may predate hex validation. Normalize only the export view model;
        // never rewrite the shared profile or its stored data.
        $cv['accent'] = '#'.Latex::normalizeHexColor((string) $cv['accent']);
        $addressParts = array_values(array_filter([
            CvPrivateData::streetLine($private),
            trim(($private['postal_code'] ?? '').' '.($private['city'] ?? '')),
            $private['country'] ?? null,
        ]));
        $cv['contact']['address'] = implode(', ', $addressParts);
        $cvSettings = ApplicationData::group($application, 'cv');
        $profileReference = $cvSettings['profile'] ?? null;
        if (is_array($profileReference)) $profileReference = reset($profileReference);
        $profileEntry = is_string($profileReference) && $profileReference !== '' ? Entries::find($profileReference) : null;
        abort_if($profileReference && (! $profileEntry || $profileEntry->collectionHandle() !== 'cv_profiles'), 422);
        $profileSlug = $profileEntry?->slug();
        $returnPath = '/cv'.($profileSlug ? '/'.$profileSlug : '');
        $publicCvPath = ! $profileEntry || $profileEntry->published() ? $returnPath : null;
        // Unpublished profiles are exportable to the owner, but must not get a public bearer link.
        $grant = $publicCvPath === null
            ? null
            : ($permanentLink
                ? CvCapabilities::permanentForLabel($returnPath, 'Bewerbungs Lebenslauf für '.$application->id())
                : CvCapabilities::temporaryForLabel($returnPath, 'Bewerbungs Lebenslauf für '.$application->id(), 15));
        $token = $grant['token'] ?? null;
        $cv['canonical_url'] = rtrim((string) config('cv.canonical_base_url'), '/').$returnPath;
        $cv['interactive_url'] = $publicCvPath === null ? null : $cv['canonical_url'].($token ? '#cv='.$token : '');
        foreach (['experience', 'education', 'projects', 'publications', 'additional_experience'] as $section) {
            foreach ($cv[$section] as &$item) {
                $item['url'] = preg_replace('/\?cv_return=.*$/', '', $item['url']);
                if ($publicCvPath !== null) {
                    $item['url'] = CvNavigation::detailUrl($item['url'], $returnPath);
                }
            }
            unset($item);
        }
        $signature = ApplicationData::group($application, 'signature');
        $signed = in_array($signature['mode'] ?? 'none', ['typed', 'handwritten'], true);
        $cv['signature_text'] = ($signature['mode'] ?? 'none') === 'typed' ? trim((string) ($signature['name'] ?? '')) ?: $cv['name'] : null;
        $handwritten = ($signature['mode'] ?? 'none') === 'handwritten';
        if ($handwritten && (! is_array($signatureSource) || ! is_file($signatureSource['path'] ?? ''))) {
            throw new \RuntimeException('Die gespeicherte private Handschrift ist für diesen Export nicht verfügbar.');
        }
        $cv['signature_image'] = $handwritten ? $signatureSource['path'] : null;
        $cv['signature_digest'] = $handwritten ? $signatureSource['sha256'] : null;
        $cv['signature_width_mm'] = $signed ? (int) ($signature['width_mm'] ?? 46) : null;
        $cv['signature_baseline_mm'] = $signed ? (int) ($signature['baseline_mm'] ?? 0) : null;
        $cv['signature_alignment'] = in_array($signature['alignment'] ?? 'left', ['left', 'center', 'right'], true)
            ? ($signature['alignment'] ?? 'left')
            : 'left';
        $cv['signed_by'] = $signed ? $cv['name'] : null;
        $cv['signed_date'] = $signed ? CvLocale::date(ApplicationData::date($application), $cv['language']) : null;
        $cv['signed_place'] = $signed ? trim((string) ($private['city'] ?? '')) : null;

        return [...$cv, 'private_export' => true,
            'sender_return_address' => implode(', ', array_slice($addressParts, 0, 2)),
        ];
    }

    private function collection(string $handle, string $locale): array
    {
        return Entries::query()->where('collection', $handle)->where('published', true)->get()
            ->filter(fn (Entry $entry) => $handle !== 'experience' || ! (bool) $entry->value('profile_only', false))
            ->sortByDesc(fn (Entry $entry) => (string) $entry->value('started_at'))
            ->map(fn (Entry $entry) => $this->entry($entry, locale: $locale))->values()->all();
    }

    private function entryReferences(mixed $references, bool $internshipSummary = false, string $locale = 'de'): array
    {
        $references = is_array($references) ? $references : ($references ? [$references] : []);

        return collect($references)
            ->map(fn ($reference) => $reference instanceof Entry ? $reference : Entries::find((string) $reference))
            ->filter(fn ($entry) => $entry instanceof Entry && $entry->published())
            ->map(fn (Entry $entry) => $this->entry($entry, $internshipSummary, $locale))
            ->values()->all();
    }

    private function milestones(mixed $references): array
    {
        $references = is_array($references) ? $references : ($references ? [$references] : []);

        return collect($references)
            ->map(fn ($reference) => $reference instanceof Entry ? $reference : Entries::find((string) $reference))
            ->filter(fn ($entry) => $entry instanceof Entry && $entry->collectionHandle() === 'cv_milestones' && $entry->published())
            ->map(fn (Entry $entry) => [
                'title' => (string) $entry->value('title', ''),
                'chronology' => (string) $entry->value('chronology', ''),
                'date' => (string) $entry->value('date_label', ''),
                'organisation' => (string) $entry->value('organisation', ''),
                'summary' => (string) $entry->value('summary', ''),
                'relations' => $this->milestoneRelations($entry),
            ])
            ->values()->all();
    }

    private function milestoneRelations(Entry $entry): array
    {
        $relations = [];
        foreach (['related_projects', 'related_experience', 'related_education'] as $handle) {
            foreach ($this->entryReferences($entry->value($handle, [])) as $item) {
                $relations[] = ['title' => $item['title'], 'url' => $item['url']];
            }
        }
        foreach ((array) $entry->value('links', []) as $link) {
            $href = $link['href'] ?? '';
            if (is_string($href) && $href !== '') {
                $relations[] = ['title' => (string) ($link['label'] ?? $href), 'url' => $href];
            }
        }

        return $relations;
    }

    private function entry(Entry $entry, bool $internshipSummary = false, string $locale = 'de'): array
    {
        return [
            'title' => (string) $entry->value('title', ''),
            'programme' => (string) $entry->value('programme', ''),
            'organisation' => (string) $entry->value('organisation', ''),
            'period' => $this->period($entry, $locale),
            'summary' => (string) (($internshipSummary ? $entry->value('internship_summary') : null) ?: $entry->value('summary', '')),
            'url' => rtrim((string) config('cv.canonical_base_url'), '/').$entry->url(),
            'type' => ucfirst((string) ($entry->value('publication_type') ?? '')),
        ];
    }

    private function period(Entry $entry, string $locale): string
    {
        if ($entry->value('period_label')) {
            return (string) $entry->value('period_label');
        }
        $format = CvLocale::monthFormat($locale);
        $start = $entry->value('started_at');
        $end = $entry->value('ended_at');
        if (! $start) {
            return $end
                ? Carbon::parse($end)->format($format)
                : ($entry->date()?->format($format) ?? '');
        }

        return Carbon::parse($start)->format($format).' – '.($end ? Carbon::parse($end)->format($format) : __('cv.present', [], $locale));
    }

    private function plainText(mixed $bard): string
    {
        if (is_string($bard)) {
            return trim(strip_tags($bard));
        }
        if (! is_array($bard)) {
            return '';
        }
        $walk = function (array $nodes) use (&$walk): array {
            $parts = [];
            foreach ($nodes as $node) {
                if (isset($node['text'])) {
                    $parts[] = $node['text'];
                }
                if (isset($node['content']) && is_array($node['content'])) {
                    $parts = [...$parts, ...$walk($node['content'])];
                }
            }

            return $parts;
        };

        return trim(implode(' ', $walk($bard)));
    }

    private function assetPath(mixed $asset): ?string
    {
        return is_string($asset) && $asset !== '' ? public_path('assets/'.$asset) : null;
    }

    private function address(array $private): ?string
    {
        $parts = array_values(array_filter([
            trim(($private['street'] ?? '').' '.($private['house_number'] ?? '')),
            trim(($private['postal_code'] ?? '').' '.($private['city'] ?? '')),
            $private['country'] ?? null,
        ]));

        return $parts ? implode(', ', $parts) : null;
    }
}
