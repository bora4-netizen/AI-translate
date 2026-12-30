<?php

namespace App\Services\AI;

/**
 * Defends XML-style prompt delimiters against breakout attempts from untrusted
 * user content. Closing tags for the given delimiter names are neutralised so
 * data can never terminate its wrapping block and inject new instructions.
 */
class PromptSanitizer
{
    /**
     * @param  array<int, string>  $tags
     */
    public static function defang(string $text, array $tags): string
    {
        foreach ($tags as $tag) {
            $pattern = '#</\s*'.preg_quote($tag, '#').'\s*>#i';
            $text = preg_replace($pattern, '<\\/'.$tag.'>', $text) ?? $text;
        }

        return $text;
    }
}
