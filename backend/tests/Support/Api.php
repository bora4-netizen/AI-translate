<?php

namespace Tests\Support;

/**
 * Small assertion helpers for the LinguaAI API response envelope.
 */
class Api
{
    public static function data($response): array
    {
        return $response->json('data') ?? [];
    }
}
