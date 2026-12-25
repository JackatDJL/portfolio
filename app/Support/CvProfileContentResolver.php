<?php

namespace App\Support;

use App\Support\I18n\CvLocale;
use App\Support\I18n\Languages;
use App\Support\I18n\PublishedTranslations;
use Illuminate\Support\HtmlString;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\GlobalSet;
use Statamic\Globals\Variables;

final class CvProfileContentResolver
{
    private const SECTIONS = ['about', 'knowledge', 'soft_skills', 'projects', 'publications', 'milestones'];

    public function __construct(private readonly PublishedTranslations $translations) {}

    public function resolve(?string $profileSlug = null, bool $allowUnpublishedProfile = false, ?string $locale = null, array $applicationSections = []): array
    {
        $cv = GlobalSet::find('cv')?->inDefaultSite();
        $site = GlobalSet::find('site')?->inDefaultSite();
        if (! $cv instanceof Variables || ! $site instanceof Variables) {
            throw new \RuntimeException('CV and site globals are required.');
        }

        $profile = $profileSlug === null
            ? null
            : Entries::query()->where('collection', 'cv_profiles')->when(! $allowUnpublishedProfile, fn ($query) => $query->whereStatus('published'))->where('slug', $profileSlug)->first();
        if ($profileSlug !== null && (! $profile instanceof Entry || (! $allowUnpublishedProfile && ! $profile->published()))) {
            abort(404);
        }

        $language = CvLocale::normalize($profile ? $profile->value('output_language') : $locale);
        $sourceMode = $profile?->value('source_mode') ?: 'custom';
        if (! in_array($sourceMode, ['custom', 'template_override', 'template_only'], true)) {
            $sourceMode = 'custom';
        }
        $template = $this->referencedEntry($profile?->value('content_template'));
        if ($template && ($template->collectionHandle() !== 'cv_profile_templates' || ! $template->published())) {
            $template = null;
        }

        if ($language !== Languages::SOURCE && $sourceMode === 'custom') {
            $inherited = array_filter(['about', 'knowledge', 'soft_skills'], fn (string $handle) =>
                ! in_array($handle, $applicationSections, true)
                && $this->sectionSelection($profile, $sourceMode, $handle) === 'inherit'
                && ! empty($cv->value($handle))
            );
            if ($inherited !== []) {
                $cvFields = $this->translations->fields('global--cv', $language, $inherited);
                abort_unless($cvFields !== null, 404);
                $cv = (clone $cv)->merge($cvFields);
            }
        }

        $sections = [];
        foreach (self::SECTIONS as $handle) {
            if (in_array($handle, $applicationSections, true)) {
                $sections[$handle] = $this->section(null, $handle);

                continue;
            }
            $selection = $this->sectionSelection($profile, $sourceMode, $handle);
            $owner = match (true) {
                $selection === 'hide' => null,
                $selection === 'override' => $profile,
                $sourceMode === 'template_only', $sourceMode === 'template_override' => $template,
                default => $cv,
            };
            $sections[$handle] = $this->section($owner, $handle);
        }

        $templateTimeline = $template?->value('interactive_timeline');
        $globalTimeline = (bool) $cv->value('interactive_timeline', false);
        $timelineSelection = $profile?->value('interactive_timeline') ?: 'inherit';
        $timelineEnabled = match ($timelineSelection) {
            'show' => true,
            'hide' => false,
            default => match ($sourceMode) {
                'template_override', 'template_only' => $template ? (bool) ($templateTimeline ?? $globalTimeline) : false,
                default => $globalTimeline,
            },
        };

        $additionalExperience = $sourceMode !== 'custom'
            ? $this->publicEntries($template?->value('additional_experience') ?? [], 'experience')
            : [];
        $internshipMode = $sourceMode !== 'custom' && (bool) $template?->value('internship_mode', false);
        $additionalExperienceIds = array_map(static fn (Entry $entry): string => $entry->id(), $additionalExperience);
        $experience = Entries::query()->where('collection', 'experience')->where('published', true)->get()
            ->reject(fn (Entry $entry) => (bool) $entry->value('profile_only', false)
                || in_array($entry->id(), $additionalExperienceIds, true))
            ->sortByDesc(fn (Entry $entry) => (string) $entry->value('started_at'))
            ->values()
            ->all();

        $education = $sourceMode !== 'custom' && $template?->value('selected_education')
            ? $this->publicEntries($template->value('selected_education'), 'education')
            : null;
        if ($language !== Languages::SOURCE) {
            $experience = $this->localizedReferences($experience, $language);
            $additionalExperience = $this->localizedReferences($additionalExperience, $language);
            $education = $this->localizedReferences($education ?? Entries::query()
                ->where('collection', 'education')->whereStatus('published')->get()
                ->sortByDesc(fn (Entry $entry) => (string) $entry->value('started_at'))->values()->all(), $language);
            foreach (['projects', 'publications', 'milestones'] as $handle) {
                $entries = $this->localizedReferences($sections[$handle]['value'], $language);
                $sections[$handle]['value'] = $entries;
                $sections[$handle]['display'] = $entries ?: null;
            }
        }

        return [
            'language' => $language,
            'source_mode' => $sourceMode,
            'profile' => $profile ? [
                'slug' => $profile->slug(),
                'title' => (string) $profile->value('title', ''),
                'recipient' => (string) $profile->value('recipient_name', ''),
                'year' => (string) $profile->value('application_year', ''),
                'context' => (string) $profile->value('optional_context', ''),
                'accent' => (string) $profile->value('accent_color', '#5adbbd'),
            ] : null,
            'template' => $template ? ['id' => $template->id(), 'title' => (string) $template->value('title', '')] : null,
            'public_identity' => [
                'name' => (string) $site->value('name', ''),
                'email' => (string) $site->value('email', ''),
                'location' => (string) $site->value('location', ''),
                'website' => (string) $site->value('website_url', ''),
                'github_url' => (string) $site->value('github_url', ''),
                'codeberg_url' => (string) $site->value('codeberg_url', ''),
                'social_links' => SocialLinks::normalize($site->value('social_links', [])),
                'short_bio' => (string) $site->value('short_bio', ''),
                'profile_image' => $this->augmentedValue($site, 'profile_image'),
                'profile_image_path' => $site->value('profile_image'),
            ],
            'selected_education' => $education,
            'experience' => $experience,
            'additional_experience' => $additionalExperience,
            'internship_mode' => $internshipMode,
            'sections' => $sections,
            'interactive_timeline' => $timelineEnabled,
            'timeline_start_year' => (int) $cv->value('timeline_start_year', now()->year),
            'print' => [
                'place' => (string) $cv->value('print_place', ''),
                'date' => (string) $cv->value('print_date', ''),
            ],
        ];
    }

    /** Resolve on a detached entry; never save changes to a shared CV profile. */
    public function resolveForApplication(\Statamic\Contracts\Entries\Entry $application): array
    {
        $settings = ApplicationData::group($application, 'cv');
        $reference = $this->referencedEntry($settings['profile'] ?? null);
        abort_if(! empty($settings['profile']) && (! $reference || $reference->collectionHandle() !== 'cv_profiles'), 422);
        $applicationSections = array_filter(self::SECTIONS, fn (string $handle) =>
            in_array($settings[$handle.'_source'] ?? 'inherit', ['hide', 'override'], true)
            || ($handle === 'about' && ! empty($settings['introduction']))
        );
        $resolved = $this->resolve($reference?->slug(), allowUnpublishedProfile: true, applicationSections: $applicationSections);
        if ($resolved['profile']) {
            $resolved['profile']['title'] = '';
            // Application rendering uses its own authorized return route rather
            // than reusing the source profile's public employer-specific identity.
            // Use the CV profile's slug for consistent URLs like /cv/tuhh-praktikum-2027
            // If no profile is selected, fall back to application slug
            if (! empty($settings['profile'])) {
                $profileEntry = $this->referencedEntry($settings['profile']);
                if ($profileEntry) {
                    $resolved['profile']['slug'] = $profileEntry->slug();
                }
            }
        }
        $overlay = Entries::make()->collection('cv_profiles')->data($settings);
        foreach (self::SECTIONS as $handle) {
            $mode = $settings[$handle.'_source'] ?? 'inherit';
            if ($mode === 'hide') {
                $resolved['sections'][$handle] = $this->section(null, $handle);
            }
            if ($mode === 'override') {
                $section = $this->section($overlay, $handle);
                if ($resolved['language'] !== Languages::SOURCE && in_array($handle, ['projects', 'publications', 'milestones'], true)) {
                    $section['value'] = $this->localizedReferences($section['value'], $resolved['language']);
                    $section['display'] = $section['value'] ?: null;
                }
                $resolved['sections'][$handle] = $section;
            }
        }
        if (($settings['about_source'] ?? 'inherit') !== 'hide' && ! empty($settings['introduction'])) {
            $resolved['sections']['about'] = ['source' => 'application', 'value' => $settings['introduction'], 'display' => new HtmlString('<p>'.nl2br(e((string) $settings['introduction'])).'</p>')];
        }
        if (! empty($settings['accent_color'])) {
            $resolved['application_accent'] = $settings['accent_color'];
        }

        return $resolved;
    }

    private function localizedReferences(array $entries, string $locale): array
    {
        return array_map(function (Entry $entry) use ($locale) {
            $localized = $this->translations->entry($entry, $locale);
            abort_unless($localized !== null, 404);

            return $localized;
        }, $entries);
    }

    private function sectionSelection(?Entry $profile, string $sourceMode, string $handle): string
    {
        if ($sourceMode === 'template_only') {
            return 'inherit';
        }

        $selectorHandle = $handle.'_source';
        $raw = $profile?->data()->all() ?? [];
        if (array_key_exists($selectorHandle, $raw) && in_array($raw[$selectorHandle], ['inherit', 'override', 'hide'], true)) {
            return $raw[$selectorHandle];
        }

        // Older custom profiles used a saved field value as an implicit override.
        if ($sourceMode === 'custom' && $this->hasRawValue($profile, $handle)) {
            return 'override';
        }

        return 'inherit';
    }

    private function section(Entry|Variables|null $owner, string $handle): array
    {
        if ($owner === null) {
            return ['source' => 'hide', 'value' => [], 'display' => null];
        }

        $value = $owner->value($handle);
        $isReferenceSection = in_array($handle, ['projects', 'publications', 'milestones'], true);
        if ($isReferenceSection) {
            $value = $this->publicEntries($value, $handle);
        }
        $display = $isReferenceSection ? ($value ?? []) : ($this->augmentedValue($owner, $handle) ?? $value ?? []);

        return [
            'source' => $owner instanceof Entry && $owner->collectionHandle() === 'cv_profile_templates' ? 'template' : 'custom',
            'value' => $value ?? [],
            'display' => empty($display) ? null : $display,
        ];
    }

    private function publicEntries(mixed $references, string $handle): array
    {
        $references = is_array($references) ? $references : ($references ? [$references] : []);

        return collect($references)
            ->map(fn ($reference) => $reference instanceof Entry ? $reference : Entries::find((string) $reference))
            ->filter(function ($entry) use ($handle) {
                if (! $entry instanceof Entry || ! $entry->published()) {
                    return false;
                }
                if ($handle === 'projects') {
                    return $entry->collectionHandle() === 'projects' && $entry->value('project_status') !== 'confidential';
                }
                if ($handle === 'publications') {
                    return $entry->collectionHandle() === 'publications';
                }
                if ($handle === 'experience') {
                    return $entry->collectionHandle() === 'experience';
                }

                return $entry->collectionHandle() === ($handle === 'education' ? 'education' : 'cv_milestones');
            })
            ->values()
            ->all();
    }

    private function hasRawValue(?Entry $entry, string $handle): bool
    {
        return $entry && array_key_exists($handle, $entry->data()->all());
    }

    private function augmentedValue(Entry|Variables $owner, string $handle): mixed
    {
        return $owner->toAugmentedArray([$handle])[$handle] ?? null;
    }

    private function referencedEntry(mixed $reference): ?Entry
    {
        if ($reference instanceof Entry) {
            return $reference;
        }
        if (is_array($reference)) {
            $reference = reset($reference);
        }
        if (! is_string($reference) || $reference === '') {
            return null;
        }

        $entry = Entries::find($reference);

        return $entry instanceof Entry ? $entry : null;
    }
}
