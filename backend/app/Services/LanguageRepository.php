<?php

namespace App\Services;

use App\Models\Language;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class LanguageRepository
{
    /** @var array<string, string> */
    protected array $aliases = [
        'zh' => 'zh-CN',
        'zh-cn' => 'zh-CN',
        'zh_cn' => 'zh-CN',
        'zh-hans' => 'zh-CN',
        'zh-sg' => 'zh-CN',
        'chinese' => 'zh-CN',
        'chinese (simplified)' => 'zh-CN',
        'simplified chinese' => 'zh-CN',
        'zh-tw' => 'zh-TW',
        'zh_tw' => 'zh-TW',
        'zh-hant' => 'zh-TW',
        'zh-hk' => 'zh-TW',
        'zh-mo' => 'zh-TW',
        'chinese (traditional)' => 'zh-TW',
        'traditional chinese' => 'zh-TW',
        'pt-br' => 'pt',
        'pt-pt' => 'pt',
        'nb' => 'no',
        'nn' => 'no',
        'iw' => 'he',
        'in' => 'id',
        'fil' => 'tl',
        'km-kh' => 'km',
        'khmer' => 'km',
        'english' => 'en',
        'thai' => 'th',
        'vietnamese' => 'vi',
        'french' => 'fr',
        'japanese' => 'ja',
        'korean' => 'ko',
        'spanish' => 'es',
        'german' => 'de',
        'lao' => 'lo',
        'burmese' => 'my',
        'myanmar' => 'my',
        'malay' => 'ms',
        'tagalog' => 'tl',
        'filipino' => 'tl',
    ];

    /** @return Collection<int, Language> */
    public function allActive(bool $fresh = false): Collection
    {
        if ($fresh) {
            Cache::forget('languages.active');
        }

        // Cache plain attribute arrays (not Eloquent objects) so every cache
        // driver, including Redis, round-trips the data safely.
        $rows = Cache::remember('languages.active', 3600, fn () => Language::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Language $language) => $language->getAttributes())
            ->all());

        return Language::hydrate($rows);
    }

    /** @return list<string> */
    public function codes(): array
    {
        return $this->allActive()->pluck('code')->values()->all();
    }

    public function exists(string $code): bool
    {
        return in_array($code, $this->codes(), true);
    }

    public function find(string $code): ?Language
    {
        return $this->allActive()->firstWhere('code', $code);
    }

    /**
     * Resolve a provider- or user-supplied language identifier to a canonical
     * active language code, or null when it is unknown/unsupported.
     */
    public function normalize(?string $value, bool $allowAuto = false): ?string
    {
        if ($value === null) {
            return null;
        }

        $raw = trim($value);

        if ($raw === '') {
            return null;
        }

        if (strtolower($raw) === 'auto') {
            return $allowAuto ? 'auto' : null;
        }

        $v = strtolower(str_replace('_', '-', $raw));

        if (isset($this->aliases[$v])) {
            return $this->aliases[$v];
        }

        $languages = $this->allActive();

        foreach ($languages as $language) {
            if (strtolower($language->code) === $v
                || strtolower($language->name) === $v
                || mb_strtolower($language->native_name) === $v) {
                return $language->code;
            }
        }

        // "French (France)" → try the part before parentheses.
        $base = trim(preg_replace('/\s*\(.*\)\s*/', '', $v));
        foreach ($languages as $language) {
            if (strtolower($language->name) === $base) {
                return $language->code;
            }
        }

        // Fall back to the primary subtag ("fr-FR" → "fr"), preferring a simple code.
        $primary = explode('-', $v)[0];
        if ($primary !== 'zh') {
            foreach ($languages as $language) {
                if (strtolower($language->code) === $primary) {
                    return $language->code;
                }
            }
        }

        return null;
    }

    public function nameForPrompt(string $code): string
    {
        $language = $this->find($code);

        if (! $language) {
            return $code;
        }

        if (strcasecmp($language->name, $language->native_name) === 0) {
            return $language->name;
        }

        return "{$language->name} ({$language->native_name})";
    }

    public function googleCode(string $code): string
    {
        return match ($code) {
            'zh-CN' => 'zh-CN',
            'zh-TW' => 'zh-TW',
            default => $code,
        };
    }

    /**
     * Whisper & most speech APIs expect ISO-639-1 primary subtags.
     */
    public function speechCode(?string $code): ?string
    {
        if (! $code || $code === 'auto') {
            return null;
        }

        return match ($code) {
            'zh-CN', 'zh-TW' => 'zh',
            'tl' => 'tl',
            'no' => 'no',
            default => explode('-', $code)[0],
        };
    }

    public function direction(string $code): string
    {
        return $this->find($code)?->direction ?? 'ltr';
    }

    public function toPublic(Language $language): array
    {
        return [
            'code' => $language->code,
            'name' => $language->name,
            'native_name' => $language->native_name,
            'direction' => $language->direction,
            'script' => $language->script,
            'flag_emoji' => $language->flag_emoji,
            'is_popular' => $language->is_popular,
            'is_active' => $language->is_active,
            'sort_order' => $language->sort_order,
        ];
    }
}
