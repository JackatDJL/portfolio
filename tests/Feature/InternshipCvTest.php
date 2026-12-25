<?php

namespace Tests\Feature;

use App\Support\CvCapabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\DataProvider;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\GlobalSet;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class InternshipCvTest extends TestCase
{
    use RefreshDatabase;

    public static function profiles(): array
    {
        return [
            ['tuhh-praktikum-2027', 'ki-praktikum-2027', 'Rescue-Line-Roboter und Simulator', 'Previewmanager Extended'],
            ['ki-praktikum-2027', 'tuhh-praktikum-2027', 'Previewmanager Extended', 'Rescue-Line-Roboter und Simulator'],
        ];
    }

    #[DataProvider('profiles')]
    public function test_internship_profile_keeps_experience_education_projects_and_private_scope(
        string $slug,
        string $other,
        string $firstProject,
        string $secondProject,
    ): void {
        $cv = GlobalSet::find('cv')->inDefaultSite();
        $original = $cv->data()->all();
        $email = 'internship@example.invalid';
        $cv->set('private_email', Crypt::encryptString($email));
        $path = '/cv/'.$slug;
        $educationTitles = $this->publishedTitles('education', 'programme');
        $experienceTitles = $this->publishedTitles('experience', excludeProfileOnly: true);
        $projectTitles = [$firstProject, $secondProject, 'Persönliche Website'];
        $voltLink = Entries::query()->where('collection', 'experience')
            ->where('slug', 'volt-link-hauptentwicklung-und-infrastruktur')->where('published', true)->first();
        $this->assertNotNull($voltLink);
        $voltTitle = (string) $voltLink->value('title');
        $voltSummary = (string) $voltLink->value('summary');


        try {
            $response = $this->get($path)->assertOk()->assertSee('Öffentliche E-Mail')->assertDontSee($email)->assertDontSee('prtop');
            $html = $response->getContent();
            $plainHtml = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $experienceSection = $this->sectionMarkup($html, 'cv-experience-title');
            $educationSection = $this->sectionMarkup($html, 'cv-education-title');
            $projectSection = $this->sectionMarkup($html, 'cv-projects-title');
            $experienceText = html_entity_decode(strip_tags($experienceSection), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $educationText = html_entity_decode(strip_tags($educationSection), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $projectText = html_entity_decode(strip_tags($projectSection), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertStringContainsString('11/2026 – heute', $projectText, 'Project date labels should match the PDF export.');
            $prex = Entries::query()->where('collection', 'projects')->where('slug', 'prex')->where('published', true)->first();
            $this->assertNotNull($prex, 'The fixture needs the prex project.');
            $this->assertStringContainsString((string) $prex->value('internship_summary'), $projectText);
            $this->assertStringNotContainsString((string) $prex->value('summary'), $projectText);

            $this->assertStringContainsString($voltTitle, $experienceText);
            $this->assertStringContainsString('Volt Europa', $experienceText);
            $this->assertStringContainsString($voltSummary, $experienceText);
            $this->assertStringNotContainsString('>Verantwortung</h2>', $html);
            $this->assertStringNotContainsString('Kurzprofil</h2>', $html);
            $this->assertLessThan(strpos($html, 'id="cv-projects-title"'), strpos($html, 'id="cv-education-title"'));

            preg_match('~<div class="cv-profile-intro cv-about">(.*?)</div>~s', $html, $introMatch);
            $this->assertNotEmpty($introMatch[1] ?? null, 'The concise introduction should appear before the experience section.');
            $introText = trim(html_entity_decode(strip_tags($introMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $profile = Entries::query()->where('collection', 'cv_profiles')->where('slug', $slug)->first();
            $templateId = (array) $profile->value('content_template');
            $template = Entries::find($templateId[0]);
            $introSource = app(\App\Support\I18n\BardText::class)->leaves($template->value('about'));
            $this->assertNotEmpty($introSource);
            foreach ($introSource as $text) {
                $this->assertStringContainsString($text, $introText);
            }

            preg_match('~<article class="cv-record">(.*?)</article>~s', $experienceSection, $roleMatch);
            $this->assertNotEmpty($roleMatch[1] ?? null, 'volt.link should use the existing experience record layout.');
            $this->assertStringContainsString('cv-record__content', $roleMatch[1]);
            $voltPeriod = (string) $voltLink->value('period_label', '');
            if ($voltPeriod !== '') {
                $this->assertStringContainsString($voltPeriod, $roleMatch[1]);
            } elseif (! $voltLink->value('started_at') && ! $voltLink->value('ended_at')) {
                $this->assertStringNotContainsString('cv-record__context', $roleMatch[1]);
            }
            preg_match('~<a[^>]+href="([^"]+)"~', $roleMatch[1], $roleLinkMatch);
            $roleHref = html_entity_decode($roleLinkMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertStringContainsString('/cv/exp/volt-link-hauptentwicklung-und-infrastruktur', $roleHref);
            $this->assertStringNotContainsString('https://volt.link', $roleHref);
            $this->assertStringContainsString('cv_return='.rawurlencode('/cv/'.$slug), $roleHref);
            $roleDetailUrl = parse_url($roleHref, PHP_URL_PATH).'?'.parse_url($roleHref, PHP_URL_QUERY);
            $roleDetail = $this->get($roleDetailUrl)
                ->assertOk()
                ->assertSee('href="/cv/'.$slug.'"', false)
                ->assertSee($voltTitle);
            if ($voltPeriod !== '') {
                $roleDetail->assertSee($voltPeriod);
            }

            foreach ([...$educationTitles, ...$experienceTitles, ...$projectTitles] as $title) {
                $this->assertStringContainsString($title, $plainHtml);
            }
            foreach ($experienceTitles as $title) {
                $this->assertStringContainsString($title, $experienceText, 'Every existing experience entry should remain in Erfahrung.');
            }
            foreach ($educationTitles as $title) {
                $this->assertStringContainsString($title, $educationText, 'Every existing education entry should appear in Bildung.');
            }
            $this->assertSequenceInOrder($educationText, $educationTitles);
            $this->assertSequenceInOrder($projectText, $projectTitles);

            $this->postJson('/cv/private-data', ['path' => $path])->assertNotFound();
            foreach ([false, true] as $authorized) {
                if ($authorized) {
                    $token = CvCapabilities::issueTemporary($path)['token'];
                    $this->postJson('/cv/token-exchange', ['path' => $path, 'token' => $token])->assertOk();
                    $this->postJson('/cv/private-data', ['path' => $path])->assertOk()->assertJson(['private_email' => $email]);
                    $this->postJson('/cv/private-data', ['path' => '/cv/'.$other])->assertNotFound();
                }

                $pdfRaw = $this->pdfRawText($path);
                $pdf = preg_replace('/\s+/u', ' ', $pdfRaw);
                $experiencePdf = $this->pdfSectionText($pdfRaw, 'Erfahrung', 'Bildung');
                $educationPdf = $this->pdfSectionText($pdfRaw, 'Bildung', 'Projekte');
                foreach (['Erfahrung', $voltTitle, 'Volt Europa', $voltSummary, 'Bildung', ...$educationTitles, 'Projekte', ...$projectTitles] as $phrase) {
                    $this->assertStringContainsString($phrase, $pdf);
                }
                foreach ($experienceTitles as $title) {
                    $this->assertStringContainsString($title, $experiencePdf, 'Every existing experience entry should remain in the PDF experience section.');
                }
                foreach ($educationTitles as $title) {
                    $this->assertStringContainsString($title, $educationPdf, 'Every existing education entry should appear in the PDF education section.');
                }
                $this->assertStringContainsString($voltTitle, $experiencePdf);
                $this->assertStringContainsString('11/2026 – heute', $pdf, 'Project date labels should match the web CV.');
                $this->assertStringContainsString((string) $prex->value('internship_summary'), $pdf);
                $this->assertStringNotContainsString((string) $prex->value('summary'), $pdf);
                $this->assertSequenceInOrder($educationPdf, $educationTitles);
                $this->assertLessThan($this->pdfHeadingPosition($pdfRaw, 'Bildung'), $this->pdfHeadingPosition($pdfRaw, 'Erfahrung'));
                $this->assertLessThan($this->pdfHeadingPosition($pdfRaw, 'Projekte'), $this->pdfHeadingPosition($pdfRaw, 'Bildung'));
                $this->assertSequenceInOrder($pdf, $projectTitles);
                $this->assertSame($authorized, str_contains($pdf, $email));
                $this->assertStringNotContainsString('prtop', $pdf);
            }
        } finally {
            $cv->data($original);
        }
    }

    public function test_standard_cv_keeps_its_complete_default_sections(): void
    {
        $html = $this->get('/cv')->assertOk()->getContent();
        $plainHtml = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringNotContainsString('cv-profile-intro', $html);
        $this->assertStringNotContainsString('>Verantwortung</h2>', $html);
        $this->assertLessThan(strpos($html, 'id="cv-education-title"'), strpos($html, 'id="cv-experience-title"'));
        $this->assertLessThan(strpos($html, 'id="cv-projects-title"'), strpos($html, 'id="cv-education-title"'));
        $projectSection = $this->sectionMarkup($html, 'cv-projects-title');
        preg_match_all('~<article class="cv-record cv-record--reference">(.*?)</article>~s', $projectSection, $projectMatches);
        $workshopMarkup = collect($projectMatches[1] ?? [])->first(
            fn (string $markup) => str_contains(strip_tags($markup), 'Workshop Nachhaltige Webentwicklung'),
        );
        $this->assertNotNull($workshopMarkup, 'The default CV should retain its workshop project.');
        preg_match('~<p class="cv-period">(.*?)</p>~s', $workshopMarkup, $workshopPeriodMatch);
        $workshopPeriod = html_entity_decode(trim(strip_tags($workshopPeriodMatch[1] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertSame('08/2025', $workshopPeriod, 'Standard CV project dates should keep their existing month-only label.');

        foreach ([...$this->publishedTitles('experience', excludeProfileOnly: true), ...$this->publishedTitles('education')] as $title) {
            $this->assertStringContainsString($title, $plainHtml);
        }

        $pdfRaw = $this->pdfRawText('/cv');
        $pdf = preg_replace('/\s+/u', ' ', $pdfRaw);
        foreach (['Erfahrung', 'Bildung', 'Projekte', ...$this->publishedTitles('experience', excludeProfileOnly: true), ...$this->publishedTitles('education')] as $phrase) {
            $this->assertStringContainsString($phrase, $pdf);
        }
        $this->assertLessThan($this->pdfHeadingPosition($pdfRaw, 'Projekte'), $this->pdfHeadingPosition($pdfRaw, 'Bildung'));
    }

    public function test_selected_existing_experience_is_not_duplicated_and_keeps_its_date(): void
    {
        $experience = Entries::query()->where('collection', 'experience')->where('published', true)->get()
            ->first(fn ($entry) => $entry->value('started_at') && ! (bool) $entry->value('profile_only', false));
        $this->assertNotNull($experience, 'The fixture needs an existing dated experience entry.');
        $prex = Entries::query()->where('collection', 'projects')->where('slug', 'prex')->where('published', true)->first();
        $this->assertNotNull($prex, 'The fixture needs the prex project.');

        $slugSuffix = bin2hex(random_bytes(5));
        $endedOnly = Entries::make()->collection('experience')->slug('ended-only-experience-'.$slugSuffix)->published(true)->data([
            'title' => 'Synthetic end-only role '.$slugSuffix,
            'organisation' => 'Synthetic organization',
            'summary' => 'Synthetic end-date fixture.',
            'ended_at' => '2024-07-31',
        ]);
        $endedOnly->save();
        $template = Entries::make()->collection('cv_profile_templates')->slug('duplicate-experience-template-'.$slugSuffix)->published(true)->data([
            'title' => 'Duplicate experience template '.$slugSuffix,
            'about' => [[
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => 'Generic additional experience introduction.']],
            ]],
            'additional_experience' => [$experience->id(), $endedOnly->id()],
            'projects' => [$prex->id()],
        ]);
        $template->save();
        $profile = Entries::make()->collection('cv_profiles')->slug('duplicate-experience-profile-'.$slugSuffix)->published(true)->data([
            'title' => 'Duplicate experience profile '.$slugSuffix,
            'source_mode' => 'template_only',
            'content_template' => $template->id(),
        ]);
        $profile->save();

        try {
            $path = '/cv/'.$profile->slug();
            $html = $this->get($path)->assertOk()->getContent();
            $experienceText = html_entity_decode(strip_tags($this->sectionMarkup($html, 'cv-experience-title')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $projectText = html_entity_decode(strip_tags($this->sectionMarkup($html, 'cv-projects-title')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $title = (string) $experience->value('title');
            $this->assertSame(1, substr_count($experienceText, $title), 'A selected existing experience should appear once in the web CV.');
            $endedOnlyTitle = (string) $endedOnly->value('title');
            $this->assertSame(1, substr_count($experienceText, $endedOnlyTitle));
            $this->assertStringContainsString('07/2024', $experienceText, 'An entry with only an end date should keep that date on the web.');
            $this->assertStringNotContainsString('cv-profile-intro', $html, 'A generic additional-experience selection must not activate internship layout.');
            $this->assertStringContainsString('cv-support__about', $html);
            $this->assertStringContainsString('Generic additional experience introduction.', $html);
            $this->assertStringContainsString((string) $prex->value('summary'), $projectText);
            $this->assertStringNotContainsString((string) $prex->value('internship_summary'), $projectText);

            $expectedPeriod = (string) $experience->value('period_label', '');
            if ($expectedPeriod === '') {
                $startedAt = Carbon::parse($experience->value('started_at'))->format('m/Y');
                $endedAt = $experience->value('ended_at')
                    ? Carbon::parse($experience->value('ended_at'))->format('m/Y')
                    : 'heute';
                $expectedPeriod = $startedAt.' – '.$endedAt;
            }
            $this->assertStringContainsString($expectedPeriod, $experienceText, 'The standard experience row should retain its date.');

            $pdfRaw = $this->pdfRawText($path);
            $experiencePdf = $this->pdfSectionText($pdfRaw, 'Erfahrung', 'Bildung');
            $pdf = preg_replace('/\s+/u', ' ', $pdfRaw);
            $this->assertSame(1, substr_count($experiencePdf, $title), 'A selected existing experience should appear once in the PDF CV.');
            $this->assertStringContainsString($expectedPeriod, $experiencePdf, 'The PDF row should retain the same date.');
            $this->assertSame(1, substr_count($experiencePdf, $endedOnlyTitle));
            $this->assertStringContainsString('07/2024', $experiencePdf, 'An entry with only an end date should keep that date in the PDF.');
            $this->assertStringContainsString('Generic additional experience introduction.', $pdf);
            $this->assertStringContainsString((string) $prex->value('summary'), $pdf);
            $this->assertStringNotContainsString((string) $prex->value('internship_summary'), $pdf);
        } finally {
            Entries::delete($profile);
            Entries::delete($template);
            Entries::delete($endedOnly);
        }
    }

    private function publishedTitles(string $collection, ?string $preferredField = null, bool $excludeProfileOnly = false): array
    {
        return Entries::query()->where('collection', $collection)->where('published', true)->get()
            ->filter(fn ($entry) => ! $excludeProfileOnly || $collection !== 'experience' || ! (bool) $entry->value('profile_only', false))
            ->sortByDesc(fn ($entry) => (string) $entry->value('started_at'))
            ->map(fn ($entry) => trim((string) ($preferredField ? ($entry->value($preferredField) ?: $entry->value('title')) : $entry->value('title'))))
            ->filter()->values()->all();
    }

    private function sectionMarkup(string $html, string $headingId): string
    {
        preg_match('~<section[^>]*aria-labelledby="'.preg_quote($headingId, '~').'"[^>]*>(.*?)</section>~s', $html, $match);
        $this->assertNotEmpty($match[1] ?? null, 'Expected CV section '.$headingId.' to render.');

        return $match[1];
    }

    private function pdfRawText(string $path): string
    {
        $pdf = $this->get($path.'/pdf')->assertOk()->streamedContent();
        $process = new Process(['pdftotext', '-raw', '-', '-']);
        $process->setInput($pdf);
        $process->mustRun();

        return $process->getOutput();
    }

    private function pdfHeadingPosition(string $text, string $heading): int
    {
        preg_match('/(?:^|[\r\n\f])\s*'.preg_quote($heading, '/').'\s*(?=$|[\r\n\f])/u', $text, $match, PREG_OFFSET_CAPTURE);
        $this->assertNotEmpty($match[0] ?? null, 'Expected standalone PDF heading '.$heading.'.');

        return $match[0][1];
    }

    private function pdfSectionText(string $text, string $heading, string $nextHeading): string
    {
        $headingPosition = $this->pdfHeadingPosition($text, $heading);
        $headingOffset = strpos($text, $heading, $headingPosition);
        $this->assertNotFalse($headingOffset, 'Expected PDF heading '.$heading.' inside its section boundary.');
        $sectionStart = $headingOffset + strlen($heading);
        $sectionEnd = $this->pdfHeadingPosition($text, $nextHeading);
        $section = substr($text, $sectionStart, $sectionEnd - $sectionStart);

        return preg_replace('/\s+/u', ' ', $section) ?? '';
    }

    private function assertSequenceInOrder(string $text, array $phrases): void
    {
        $lastPosition = -1;

        foreach ($phrases as $phrase) {
            $position = strpos($text, $phrase);
            $this->assertNotFalse($position, 'Expected to find '.$phrase.'.');
            $this->assertGreaterThan($lastPosition, $position, 'Expected '.$phrase.' to follow the preceding item.');
            $lastPosition = $position;
        }
    }
}
