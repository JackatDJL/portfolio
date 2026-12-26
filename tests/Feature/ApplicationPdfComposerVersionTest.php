<?php

namespace Tests\Feature;

use App\Support\ApplicationPdfExporter;
use ReflectionMethod;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Tests\TestCase;

class ApplicationPdfComposerVersionTest extends TestCase
{
    public function test_composer_version_starts_python_once_until_the_interpreter_changes(): void
    {
        $python = tempnam(sys_get_temp_dir(), 'fake-python-');
        $counter = $python.'.count';
        file_put_contents($python, "#!/bin/sh\nprintf 'x\\n' >> '$counter'\nprintf '6.21.4\\n'\n");
        chmod($python, 0700);
        touch($python, time() - 60);
        clearstatcache();
        config(['applications.python' => $python]);
        $version = new ReflectionMethod(ApplicationPdfExporter::class, 'composerVersion');
        $exporter = app(ApplicationPdfExporter::class);

        try {
            $this->assertSame('6.21.4', $version->invoke($exporter));
            $this->assertSame('6.21.4', $version->invoke($exporter));
            $this->assertCount(1, file($counter));

            touch($python, time());
            clearstatcache();
            $version->invoke($exporter);
            $this->assertCount(2, file($counter));

            $this->travel(61)->minutes();
            $version->invoke($exporter);
            $this->assertCount(3, file($counter));
        } finally {
            @unlink($python);
            @unlink($counter);
        }
    }

    public function test_a_failed_version_lookup_is_not_cached(): void
    {
        config(['applications.python' => '/bin/false']);
        $version = new ReflectionMethod(ApplicationPdfExporter::class, 'composerVersion');
        $exporter = app(ApplicationPdfExporter::class);

        foreach ([1, 2] as $attempt) {
            try {
                $version->invoke($exporter);
                $this->fail('A broken interpreter must stop the export.');
            } catch (ProcessFailedException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
