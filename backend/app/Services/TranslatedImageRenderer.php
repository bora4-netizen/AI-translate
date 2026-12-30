<?php

namespace App\Services;

/**
 * Builds a translated image as a self-contained SVG: the original bitmap is
 * embedded and translated text is drawn over each OCR bounding box with
 * wrapping, auto-shrinking and clipping so layout and reading order roughly
 * match the source. SVG keeps complex scripts (Khmer, Thai, CJK, Arabic)
 * shapeable by the browser when rendered or rasterised client-side.
 */
class TranslatedImageRenderer
{
    protected const FONT_STACK = "'Kantumruy Pro', 'Noto Sans Khmer', 'Noto Sans Thai', 'Noto Sans SC', 'Noto Sans', 'Inter', Arial, sans-serif";

    /**
     * @param  array<int, array{translated_text: string, bbox: array{x: float, y: float, width: float, height: float}}>  $blocks
     */
    public function render(string $imageContents, string $mimeType, int $width, int $height, array $blocks): string
    {
        $width = max(1, $width);
        $height = max(1, $height);
        $encoded = base64_encode($imageContents);

        $defs = [];
        $overlays = [];

        foreach ($blocks as $index => $block) {
            $text = trim((string) ($block['translated_text'] ?? ''));

            if ($text === '') {
                continue;
            }

            $bbox = $block['bbox'] ?? [];
            $bx = max(0.0, min(1.0, (float) ($bbox['x'] ?? 0.05)));
            $by = max(0.0, min(1.0, (float) ($bbox['y'] ?? 0.05)));
            $bw = max(0.0, min(1.0 - $bx, (float) ($bbox['width'] ?? 0.9)));
            $bh = max(0.0, min(1.0 - $by, (float) ($bbox['height'] ?? 0.08)));

            $x = $bx * $width;
            $y = $by * $height;
            $w = max(4.0, $bw * $width);
            $h = max(4.0, $bh * $height);

            $rtl = (bool) preg_match('/[\x{0590}-\x{08FF}]/u', $text);
            $pad = max(1.0, min(5.0, $h * 0.1));

            [$fontSize, $lines, $lineHeight] = $this->fitText($text, $w - 2 * $pad, $h - 2 * $pad);

            $rectX = round($x, 2);
            $rectY = round($y, 2);
            $rectW = round($w, 2);
            $rectH = round($h, 2);
            $clipId = 'clip-'.$index;

            $defs[] = '<clipPath id="'.$clipId.'"><rect x="'.$rectX.'" y="'.$rectY.'" width="'.$rectW.'" height="'.$rectH.'" rx="2"/></clipPath>';

            $anchorX = $rtl ? round($x + $w - $pad, 2) : round($x + $pad, 2);
            $firstBaseline = round($y + $pad + $fontSize * 0.82, 2);
            $anchor = $rtl ? 'end' : 'start';
            $direction = $rtl ? ' direction="rtl"' : '';

            $tspans = '';
            foreach ($lines as $lineIndex => $line) {
                $dy = $lineIndex === 0 ? 0 : round($lineHeight, 2);
                $safe = htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $tspans .= '<tspan x="'.$anchorX.'" dy="'.$dy.'">'.$safe.'</tspan>';
            }

            $overlays[] = '<g clip-path="url(#'.$clipId.')">'
                .'<rect x="'.$rectX.'" y="'.$rectY.'" width="'.$rectW.'" height="'.$rectH.'" rx="2" fill="#ffffff" fill-opacity="0.95"/>'
                .'<text x="'.$anchorX.'" y="'.$firstBaseline.'" font-family="'.self::FONT_STACK.'" font-size="'.round($fontSize, 2).'" font-weight="500" fill="#111827" text-anchor="'.$anchor.'"'.$direction.' xml:space="preserve">'.$tspans.'</text>'
                .'</g>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">'
            .'<title>LinguaAI translated image</title>'
            .'<defs>'.implode('', $defs).'</defs>'
            .'<image x="0" y="0" width="'.$width.'" height="'.$height.'" href="data:'.$mimeType.';base64,'.$encoded.'"/>'
            .implode('', $overlays)
            .'</svg>';
    }

    /**
     * Find the largest font size (7–64px) whose wrapped text fits the box.
     *
     * @return array{0: float, 1: array<int, string>, 2: float} [fontSize, lines, lineHeight]
     */
    public function fitText(string $text, float $maxWidth, float $maxHeight): array
    {
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $start = max(8.0, min(64.0, $maxHeight * 0.72));
        $minFont = 7.0;

        $fontSize = $start;
        $best = null;

        for ($i = 0; $i < 30; $i++) {
            $lineHeight = $fontSize * 1.22;
            $maxLines = max(1, (int) floor(($maxHeight + ($lineHeight - $fontSize)) / $lineHeight));
            $lines = $this->wrap($text, $maxWidth, $fontSize);
            $best = [$fontSize, $lines, $lineHeight];

            if (count($lines) <= $maxLines) {
                return $best;
            }

            if ($fontSize <= $minFont) {
                break;
            }

            $fontSize = max($minFont, $fontSize * 0.88);
        }

        [$fontSize] = $best ?? [$minFont, [$text], $minFont * 1.22];
        $lines = $this->wrap($text, $maxWidth, $fontSize);
        $lineHeight = $fontSize * 1.22;
        $maxLines = max(1, (int) floor(($maxHeight + ($lineHeight - $fontSize)) / $lineHeight));

        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $last = end($lines);
            $lines[count($lines) - 1] = rtrim(mb_substr($last, 0, max(1, mb_strlen($last) - 1))).'…';
        }

        return [$fontSize, $lines, $lineHeight];
    }

    /**
     * Greedy word wrapping with character-width estimates per script.
     *
     * @return array<int, string>
     */
    protected function wrap(string $text, float $maxWidth, float $fontSize): array
    {
        $maxWidth = max(4.0, $maxWidth);
        $noSpaceScripts = (bool) preg_match('/^[\x{1780}-\x{17FF}\x{0E00}-\x{0E7F}\x{0E80}-\x{0EFF}\x{1000}-\x{109F}\x{3000}-\x{30FF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}]+$/u', $text);

        $tokens = $noSpaceScripts
            ? (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            : (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $joiner = $noSpaceScripts ? '' : ' ';
        $lines = [];
        $current = '';
        $currentWidth = 0.0;

        foreach ($tokens as $token) {
            $tokenWidth = $this->estimateWidth($token, $fontSize);
            $candidate = $current === '' ? $token : $current.$joiner.$token;
            $candidateWidth = $current === '' ? $tokenWidth : $currentWidth + $this->estimateWidth($joiner, $fontSize) + $tokenWidth;

            if ($candidateWidth <= $maxWidth || $current === '') {
                if ($tokenWidth <= $maxWidth || $current !== '') {
                    $current = $candidate;
                    $currentWidth = $candidateWidth;

                    continue;
                }

                // Single token wider than the line: hard-split by characters.
                $chunks = $this->splitByWidth($token, $maxWidth, $fontSize);
                $last = array_pop($chunks);
                foreach ($chunks as $chunk) {
                    $lines[] = $chunk;
                }
                $current = (string) $last;
                $currentWidth = $this->estimateWidth($current, $fontSize);

                continue;
            }

            $lines[] = $current;
            $current = $token;
            $currentWidth = $tokenWidth;

            if ($currentWidth > $maxWidth) {
                $chunks = $this->splitByWidth($current, $maxWidth, $fontSize);
                $last = array_pop($chunks);
                foreach ($chunks as $chunk) {
                    $lines[] = $chunk;
                }
                $current = (string) $last;
                $currentWidth = $this->estimateWidth($current, $fontSize);
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }

    /**
     * @return array<int, string>
     */
    protected function splitByWidth(string $token, float $maxWidth, float $fontSize): array
    {
        $chars = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $chunks = [];
        $current = '';
        $currentWidth = 0.0;

        foreach ($chars as $char) {
            $charWidth = $this->estimateWidth($char, $fontSize);

            if ($current !== '' && $currentWidth + $charWidth > $maxWidth) {
                $chunks[] = $current;
                $current = '';
                $currentWidth = 0.0;
            }

            $current .= $char;
            $currentWidth += $charWidth;
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    protected function estimateWidth(string $text, float $fontSize): float
    {
        $width = 0.0;

        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            $cp = mb_ord($char, 'UTF-8');

            if ($cp >= 0x300 && $cp <= 0x36F) {
                // Combining diacritical marks have (near) zero advance width.
                continue;
            }

            if (($cp >= 0x4E00 && $cp <= 0x9FFF) || ($cp >= 0x3040 && $cp <= 0x30FF) || ($cp >= 0xAC00 && $cp <= 0xD7AF)) {
                $width += 1.0 * $fontSize;
            } elseif ($cp >= 0x1780 && $cp <= 0x17FF) {
                // Khmer clusters: base consonant plus optional subscript/vowels.
                $width += 0.62 * $fontSize;
            } elseif (($cp >= 0x0E00 && $cp <= 0x0E7F) || ($cp >= 0x1000 && $cp <= 0x109F)) {
                $width += 0.6 * $fontSize;
            } elseif ($cp >= 0x0590 && $cp <= 0x08FF) {
                $width += 0.56 * $fontSize;
            } elseif ($char === ' ' || $char === 'i' || $char === 'l' || $char === '.' || $char === ',' || $char === '\'') {
                $width += 0.3 * $fontSize;
            } elseif (ctype_upper($char) || $char === 'm' || $char === 'w' || $char === 'M' || $char === 'W') {
                $width += 0.72 * $fontSize;
            } else {
                $width += 0.55 * $fontSize;
            }
        }

        return $width;
    }
}
