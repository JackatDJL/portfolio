<?php

namespace Tests\Unit;

use App\Support\I18n\BardText;
use PHPUnit\Framework\TestCase;

final class BardTextTest extends TestCase
{
    public function test_duplicate_text_keeps_its_identity_on_reorder_and_non_text_is_preserved(): void
    {
        $paragraph = static fn (string $id, array $marks = []) => [
            'type' => 'paragraph',
            'attrs' => ['translationId' => $id],
            'content' => [['type' => 'text', 'text' => 'Gleich', 'marks' => $marks]],
        ];
        $link = [['type' => 'link', 'attrs' => ['href' => '/projekte']]];
        $first = $paragraph('353be00d-bcc4-427e-b7f6-4d555e5b6fb3', $link);
        $second = $paragraph('3d4c37bf-437a-410c-9633-55ea0eae486e');
        $code = ['type' => 'codeBlock', 'content' => [['type' => 'text', 'text' => 'echo 42']]];
        $set = ['type' => 'set', 'attrs' => ['values' => ['type' => 'figure', 'image' => 'example.jpg']]];

        $text = new BardText;
        $leaves = $text->leaves([$first, $second, $code, $set]);
        $this->assertSame(['Gleich', 'Gleich'], array_values($leaves));
        $result = $text->apply([$set, $second, $code, $first], array_combine(array_keys($leaves), ['First', 'Second']));

        $this->assertSame($set, $result[0]);
        $this->assertSame('Second', $result[1]['content'][0]['text']);
        $this->assertSame($code, $result[2]);
        $this->assertSame('First', $result[3]['content'][0]['text']);
        $this->assertSame($link, $result[3]['content'][0]['marks']);
    }
}
