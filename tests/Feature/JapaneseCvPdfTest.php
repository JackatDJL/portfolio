<?php

namespace Tests\Feature;

use App\Support\CvPdfRenderer;
use App\Support\CvViewModel;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class JapaneseCvPdfTest extends TestCase
{
    public function test_lualatex_embeds_and_extracts_japanese_text(): void
    {
        $tools = new ExecutableFinder;
        if (! $tools->find(config('cv.lualatex')) || ! $tools->find('pdftotext')) {
            $this->markTestSkipped('LuaLaTeX and pdftotext are required.');
        }

        $model = app(CvViewModel::class)->make();
        $model['language'] = 'ja';
        $model['about'] = '日本語の文章';
        $pdf = app(CvPdfRenderer::class)->renderViewModel($model);

        try {
            $text = (new Process(['pdftotext', $pdf, '-']))->mustRun()->getOutput();
            $this->assertStringContainsString('日本語の文章', $text);
            $this->assertStringContainsString('職歴', $text);
        } finally {
            unlink($pdf);
        }
    }
}
