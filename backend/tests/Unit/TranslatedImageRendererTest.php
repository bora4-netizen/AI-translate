<?php

namespace Tests\Unit;

use App\Services\TranslatedImageRenderer;
use Tests\TestCase;

class TranslatedImageRendererTest extends TestCase
{
    protected TranslatedImageRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->renderer = new TranslatedImageRenderer;
    }

    public function test_svg_embeds_original_image_and_translated_overlays(): void
    {
        $svg = $this->renderer->render('PNGDATA', 'image/png', 800, 600, [
            ['translated_text' => 'Welcome to LinguaAI', 'bbox' => ['x' => 0.1, 'y' => 0.2, 'width' => 0.4, 'height' => 0.1]],
        ]);

        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $svg);
        $this->assertStringContainsString('<svg xmlns="http://www.w3.org/2000/svg"', $svg);
        $this->assertStringContainsString('width="800" height="600" viewBox="0 0 800 600"', $svg);
        $this->assertStringContainsString('href="data:image/png;base64,'.base64_encode('PNGDATA').'"', $svg);
        $this->assertStringContainsString('<clipPath id="clip-0">', $svg);
        $this->assertStringContainsString('Welcome', $svg);
        $this->assertStringContainsString('Kantumruy Pro', $svg);
        $this->assertStringContainsString('fill="#ffffff"', $svg);
    }

    public function test_empty_translations_are_skipped(): void
    {
        $svg = $this->renderer->render('X', 'image/png', 100, 100, [
            ['translated_text' => '   ', 'bbox' => ['x' => 0, 'y' => 0, 'width' => 1, 'height' => 1]],
            ['translated_text' => 'Visible', 'bbox' => ['x' => 0.1, 'y' => 0.1, 'width' => 0.8, 'height' => 0.4]],
        ]);

        $this->assertStringNotContainsString('clip-0', $svg);
        $this->assertStringContainsString('clip-1', $svg);
        $this->assertStringContainsString('Visible', $svg);
    }

    public function test_special_characters_are_xml_escaped(): void
    {
        $svg = $this->renderer->render('X', 'image/jpeg', 400, 200, [
            ['translated_text' => '5 < 10 & "quoted"', 'bbox' => ['x' => 0.1, 'y' => 0.1, 'width' => 0.8, 'height' => 0.3]],
        ]);

        $this->assertStringContainsString('&lt;', $svg);
        $this->assertStringContainsString('&amp;', $svg);
        $this->assertStringContainsString('&quot;', $svg);
        $this->assertStringNotContainsString('5 < 10', $svg);
        $this->assertNotFalse(simplexml_load_string($svg), 'SVG must be well-formed XML');
    }

    public function test_rtl_text_uses_right_to_left_direction_and_end_anchor(): void
    {
        $svg = $this->renderer->render('X', 'image/png', 400, 200, [
            ['translated_text' => 'مرحبا بكم في لينغوا', 'bbox' => ['x' => 0.2, 'y' => 0.2, 'width' => 0.5, 'height' => 0.2]],
        ]);

        $this->assertStringContainsString('direction="rtl"', $svg);
        $this->assertStringContainsString('text-anchor="end"', $svg);
        $this->assertStringContainsString('مرحبا', $svg);
        $this->assertNotFalse(simplexml_load_string($svg));
    }

    public function test_khmer_text_is_wrapped_by_cluster_with_khmer_font(): void
    {
        [$fontSize, $lines, $lineHeight] = $this->renderer->fitText(str_repeat('សួស្តីពិភពលោក ', 20), 120, 40);

        $this->assertGreaterThanOrEqual(7.0, $fontSize);
        $this->assertGreaterThan(1, count($lines));
        $this->assertGreaterThan($fontSize, $lineHeight);
        $joined = implode('', $lines);
        $this->assertStringContainsString('សួស្តី', $joined);

        $svg = $this->renderer->render('X', 'image/png', 300, 200, [
            ['translated_text' => str_repeat('សួស្តីពិភពលោក ', 20), 'bbox' => ['x' => 0, 'y' => 0, 'width' => 0.4, 'height' => 0.2]],
        ]);
        $this->assertStringContainsString('Noto Sans Khmer', $svg);
        $this->assertGreaterThanOrEqual(2, substr_count($svg, '<tspan'));
    }

    public function test_overflowing_text_is_truncated_with_ellipsis(): void
    {
        [$fontSize, $lines] = $this->renderer->fitText(str_repeat('supercalifragilistic ', 50), 40, 12);

        $this->assertSame(7.0, $fontSize);
        $this->assertStringEndsWith('…', end($lines));
    }

    public function test_out_of_range_bboxes_are_clamped_to_canvas(): void
    {
        $svg = $this->renderer->render('X', 'image/png', 200, 200, [
            ['translated_text' => 'Clamped', 'bbox' => ['x' => 2.0, 'y' => -1.0, 'width' => 5.0, 'height' => -3.0]],
        ]);

        $this->assertNotFalse(simplexml_load_string($svg));
        // clamp x to 1.0 -> 200px, width min 4px; geometry still valid
        $this->assertMatchesRegularExpression('/<rect x="200" y="0" width="4" height="4"/', $svg);
    }
}
