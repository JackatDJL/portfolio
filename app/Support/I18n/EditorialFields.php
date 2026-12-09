<?php

namespace App\Support\I18n;

use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;

final class EditorialFields
{
    private const ENTRIES = [
        'posts' => ['title', 'summary', 'content', 'seo_title', 'seo_description'],
        'projects' => ['title', 'summary', 'content', 'seo_title', 'seo_description'],
        'experience' => ['title', 'summary', 'period_label', 'body', 'links'],
        'education' => ['title', 'programme', 'summary', 'content', 'seo_title', 'seo_description'],
        'publications' => ['title', 'abstract', 'content', 'seo_title', 'seo_description'],
        'pages' => ['title', 'content', 'seo_title', 'seo_description'],
        'cv_milestones' => ['title', 'summary', 'date_label', 'body', 'links'],
    ];

    private const GLOBALS = [
        'home' => ['intro'],
        'now' => ['intro', 'homepage_summary', 'homepage_button_label', 'homepage_links'],
        'site' => ['short_bio', 'content_license_name', 'social_links'],
        'cv' => ['about', 'knowledge', 'soft_skills'],
    ];

    public function __construct(private readonly FieldText $text) {}

    public function source(string $reference, string $field): string|array
    {
        [$owner, $allowed] = $this->owner($reference);
        abort_unless(in_array($field, $allowed, true), 404);
        $value = $owner->value($field) ?? '';
        abort_unless(is_string($value) || is_array($value), 404);

        return $value;
    }

    public function fields(string $reference): array
    {
        [$owner, $allowed] = $this->owner($reference);

        $fields = [];
        foreach ($allowed as $field) {
            $value = $owner->value($field);
            if ((is_string($value) || is_array($value))
                && array_filter($this->text->leaves($field, $value), fn ($text) => trim($text) !== '') !== []) {
                $fields[$field] = $value;
            }
        }

        return $fields;
    }

    private function owner(string $reference): array
    {
        [$type, $id] = array_pad(explode('--', $reference, 2), 2, null);

        if ($type === 'entry' && $id !== null) {
            $owner = Entry::find($id);
            $allowed = $owner ? self::ENTRIES[$owner->collectionHandle()] ?? [] : [];
            abort_unless($owner && $owner->status() === 'published' && $owner->value('project_status') !== 'confidential'
                && ! $owner->private() && ! $owner->value('profile_only', false)
                && ! $owner->value('protect') && ! config('statamic.protect.default'), 404);
        } else {
            abort_unless($type === 'global' && isset(self::GLOBALS[$id]), 404);
            $owner = GlobalSet::find($id)?->inDefaultSite();
            $allowed = self::GLOBALS[$id];
        }

        abort_unless($owner && $allowed !== [], 404);

        return [$owner, $allowed];
    }
}
