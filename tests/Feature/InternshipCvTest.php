<?php

namespace Tests\Feature;

use App\Support\CvCapabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\DataProvider;
use Statamic\Facades\GlobalSet;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class InternshipCvTest extends TestCase
{
    use RefreshDatabase;

    public static function profiles(): array
    {
        return [
            ['tuhh-praktikum-2027', 'ki-praktikum-2027', 'Rescue-Line-Roboter und Simulator', 'Previewmanager Extended', 'zweiten Platz'],
            ['ki-praktikum-2027', 'tuhh-praktikum-2027', 'Previewmanager Extended', 'Rescue-Line-Roboter und Simulator', 'Coding-Agenten'],
        ];
    }

    #[DataProvider('profiles')]
    public function test_profile_order_and_private_scope(string $slug, string $other, string $first, string $second, string $focus): void
    {
        $cv = GlobalSet::find('cv')->inDefaultSite();
        $original = $cv->data()->all();
        $email = 'internship@example.invalid';
        $cv->set('private_email', Crypt::encryptString($email));
        $path = '/cv/'.$slug;

        try {
            $this->get($path)->assertOk()->assertSeeInOrder(['Kurzprofil', $focus, 'Projekte', $first, $second, 'volt.link'])
                ->assertSee('Öffentliche E-Mail')->assertDontSee($email)->assertDontSee('prtop');
            $this->postJson('/cv/private-data', ['path' => $path])->assertNotFound();
            foreach ([false, true] as $authorized) {
                if ($authorized) {
                    $token = CvCapabilities::issueTemporary($path)['token'];
                    $this->postJson('/cv/token-exchange', ['path' => $path, 'token' => $token])->assertOk();
                    $this->postJson('/cv/private-data', ['path' => $path])->assertOk()->assertJson(['private_email' => $email]);
                    $this->postJson('/cv/private-data', ['path' => '/cv/'.$other])->assertNotFound();
                }
                $pdf = $this->get($path.'/pdf')->assertOk()->streamedContent();
                $process = new Process(['pdftotext', '-raw', '-', '-']);
                $process->setInput($pdf)->mustRun();
                $text = preg_replace('/\s+/u', ' ', $process->getOutput());
                foreach (['Kurzprofil', $focus, $first, $second, 'volt.link'] as $phrase) {
                    $this->assertStringContainsString($phrase, $text);
                }
                $this->assertLessThan(strpos($text, $second), strpos($text, $first));
                $this->assertSame($authorized, str_contains($text, $email));
                $this->assertStringNotContainsString('prtop', $text);
            }
        } finally {
            $cv->data($original);
        }
    }
}
