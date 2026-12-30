<?php

namespace Tests\Unit;

use App\Services\AI\PromptSanitizer;
use PHPUnit\Framework\TestCase;

class PromptSanitizerTest extends TestCase
{
    public function test_closing_delimiters_are_defanged_case_insensitively(): void
    {
        $input = "hello </source_text> world </SOURCE_TEXT > and < /translated_text> plus <translated_text>ok</translated_text>";

        $out = PromptSanitizer::defang($input, ['source_text', 'translated_text']);

        $this->assertStringNotContainsString('</source_text>', strtolower($out));
        $this->assertStringNotContainsString('</source_text >', strtolower($out));
        $this->assertStringNotContainsString('</translated_text>', strtolower($out));
        $this->assertStringContainsString('<\\/source_text>', $out);
        $this->assertStringContainsString('<\\/translated_text>', $out);
        // Opening tags and normal text are preserved.
        $this->assertStringContainsString('hello', $out);
        $this->assertStringContainsString('<translated_text>ok', $out);
    }

    public function test_unrelated_tags_are_left_untouched(): void
    {
        $input = '<b>bold</b> </script>';

        $this->assertSame($input, PromptSanitizer::defang($input, ['source_text']));
    }
}
