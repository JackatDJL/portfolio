<?php

namespace Tests\Feature;

use App\Support\CvCapabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ['tuhh-praktikum-2027', 'ki-praktikum-2027', 'Rescue-Line-Roboter und Simulator', 'Previewmanager Extended', 'Softwareentwicklung und Robotik'],
            ['ki-praktikum-2027', 'tuhh-praktikum-2027', 'Previewmanager Extended', 'Rescue-Line-Roboter und Simulator', 'Coding-Agenten und prex'],
        ];
    }

    #[DataProvider('profiles')]
    public function test_internship_profile_keeps_experience_education_projects_and_private_scope(
        string $slug,
        string $other,
        string $firstProject,
        string $secondProject,
        string $focus,
    ): void {
        $cv = GlobalSet::find('cv')->inDefaultSite();
        $original = $cv->data()->all();
        $email = 'internship@example.invalid';
        $cv->set('private_email', Crypt::encryptString($email));
        $path = '/cv/'.$slug;
        $educationTitles = $this->publishedTitles('education', 'programme');
        $experienceTitles = $this->publishedTitles('experience');
        $projectTitles = [$firstProject, $secondProject, 'Persönliche Website'];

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

            $this->assertStringContainsString('Hauptentwickler und Maintainer für volt.link', $experienceText);
            $this->assertStringContainsString('Volt Europa', $experienceText);
            $this->assertStringContainsString('Auf Europa-Ebene entwickle und warte ich die Infrastruktur von volt.link.', $experienceText);
            $this->assertStringNotContainsString('>Verantwortung</h2>', $html);
            $this->assertStringNotContainsString('Kurzprofil</h2>', $html);
            $this->assertStringContainsString($focus, $plainHtml);
            $this->assertLessThan(strpos($html, 'id="cv-projects-title"'), strpos($html, 'id="cv-education-title"'));

            preg_match('~<div class="cv-profile-intro cv-about">(.*?)</div>~s', $html, $introMatch);
            $this->assertNotEmpty($introMatch[1] ?? null, 'The concise introduction should appear before the experience section.');
            $introText = trim(html_entity_decode(strip_tags($introMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $this->assertLessThanOrEqual(2, preg_match_all('/[.!?]+/u', $introText));
            $this->assertLessThanOrEqual(180, mb_strlen($introText));

            preg_match('~<article class="cv-record cv-record--undated">(.*?)</article>~s', $experienceSection, $roleMatch);
            $this->assertNotEmpty($roleMatch[1] ?? null, 'volt.link should use the existing experience record layout.');
            $this->assertStringContainsString('cv-record__content', $roleMatch[1]);
            $this->assertStringNotContainsString('cv-record__context', $roleMatch[1], 'The role has no date, so no date column should render.');
            preg_match('~<a[^>]+href="([^"]+)"~', $roleMatch[1], $roleLinkMatch);
            $roleHref = html_entity_decode($roleLinkMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertStringContainsString('/cv/exp/volt-link-hauptentwicklung-und-infrastruktur', $roleHref);
            $this->assertStringNotContainsString('https://volt.link', $roleHref);
            $this->get('/cv/exp/volt-link-hauptentwicklung-und-infrastruktur')
                ->assertOk()
                ->assertSee('Hauptentwickler und Maintainer für volt.link');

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
                foreach (['Erfahrung', 'Hauptentwickler und Maintainer für volt.link', 'Volt Europa', 'Auf Europa-Ebene entwickle und warte ich die Infrastruktur von volt.link.', 'Bildung', ...$educationTitles, 'Projekte', ...$projectTitles] as $phrase) {
                    $this->assertStringContainsString($phrase, $pdf);
                }
                foreach ($experienceTitles as $title) {
                    $this->assertStringContainsString($title, $experiencePdf, 'Every existing experience entry should remain in the PDF experience section.');
                }
                foreach ($educationTitles as $title) {
                    $this->assertStringContainsString($title, $educationPdf, 'Every existing education entry should appear in the PDF education section.');
                }
                $this->assertStringContainsString('Hauptentwickler und Maintainer für volt.link', $experiencePdf);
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
