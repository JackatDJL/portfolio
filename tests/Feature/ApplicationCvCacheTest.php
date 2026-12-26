<?php

namespace Tests\Feature;

use App\Support\ApplicationData;
use App\Support\CvPdfRenderer;
use App\Support\PrivateHandwrittenSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApplicationPdfFixture;
use Tests\Support\HandwrittenSignatureFixture;
use Tests\TestCase;

class ApplicationCvCacheTest extends TestCase
{
    use RefreshDatabase;

    private ApplicationPdfFixture $fixture;

    private string $counter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new ApplicationPdfFixture;
        $this->counter = $this->fixture->root.'/compiles';
        $binary = $this->fixture->root.'/fake-lualatex';
        file_put_contents($binary, <<<SH
            #!/bin/sh
            for a in "\$@"; do case "\$a" in --version) echo fake; exit 0;; --output-directory=*) out=\${a#*=};; esac; done
            echo x >> '{$this->counter}'
            printf '%%PDF-1.4\\n%%%%EOF\\n' > "\$out/cv.pdf"
            SH);
        chmod($binary, 0700);
        config(['cv.lualatex' => $binary]);
    }

    protected function tearDown(): void
    {
        $this->fixture->cleanup();
        parent::tearDown();
    }

    public function test_repeat_requests_reuse_one_compile_and_each_get_a_private_disposable_copy(): void
    {
        $first = $this->renderCv();
        unlink($first); // Controllers delete the file after sending it.
        $second = $this->renderCv();

        $this->assertNotSame($first, $second);
        $this->assertSame('%PDF-', file_get_contents($second, false, null, 0, 5));
        $this->assertSame(0600, fileperms($second) & 0777);
        $this->assertCompiles(1);

        $cached = glob($this->fixture->root.'/cache/*/cv/*.pdf');
        $this->assertCount(1, $cached);
        $this->assertSame(0600, fileperms($cached[0]) & 0777);
        $this->assertSame(0700, fileperms(dirname($cached[0])) & 0777);
    }

    public function test_content_changes_and_grant_rotation_recompile(): void
    {
        $this->renderCv();
        $cv = ApplicationData::group($this->fixture->entry, 'cv');
        $cv['introduction'] = 'Geänderte Einleitung.';
        $this->fixture->entry->set('cv', ApplicationData::encrypt([$cv]));
        $this->renderCv();
        $this->assertCompiles(2);

        $this->travel(16)->minutes();
        $this->renderCv();
        $this->assertCompiles(3);
    }

    public function test_handwriting_is_keyed_by_its_bytes_not_its_random_work_path(): void
    {
        $signature = app(PrivateHandwrittenSignature::class);
        $signature->save('data:image/png;base64,'.base64_encode(HandwrittenSignatureFixture::png()));
        $this->fixture->entry->set('signature', ApplicationData::encrypt([['mode' => 'handwritten', 'width_mm' => 46, 'baseline_mm' => 0]]));

        $this->renderCv();
        $this->renderCv();
        $this->assertCompiles(1);
    }

    public function test_expired_copies_are_removed(): void
    {
        $this->renderCv();
        $cached = glob($this->fixture->root.'/cache/*/cv/*.pdf')[0];
        touch($cached, time() - 901);
        clearstatcache();

        $this->renderCv();
        $this->assertCompiles(2);
        $this->assertCount(1, glob($this->fixture->root.'/cache/*/cv/*.pdf'));
    }

    private function renderCv(): string
    {
        return app(CvPdfRenderer::class)->renderApplication($this->fixture->entry);
    }

    private function assertCompiles(int $expected): void
    {
        $this->assertCount($expected, file($this->counter));
    }
}
