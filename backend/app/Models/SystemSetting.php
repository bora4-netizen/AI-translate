<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    protected $fillable = [
        'group',
        'key',
        'value',
        'type',
        'is_secret',
        'description',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_secret' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    public static function flushCache(?string $key = null): void
    {
        if ($key !== null) {
            Cache::forget('system_setting:'.$key);

            return;
        }
    }

    protected static function booted(): void
    {
        static::saved(fn (self $setting) => static::flushCache($setting->key));
        static::deleted(fn (self $setting) => static::flushCache($setting->key));
    }

    /**
     * Read a setting (DB override or provided default) with decryption for secrets.
     */
    public static function getValue(string $key, mixed $default = null, bool $raw = false): mixed
    {
        $row = Cache::rememberForever('system_setting:'.$key, function () use ($key) {
            $setting = static::query()->where('key', $key)->first();

            return $setting ? [
                'value' => $setting->value,
                'type' => $setting->type,
                'is_secret' => $setting->is_secret,
            ] : null;
        });

        if (! is_array($row)) {
            return $default;
        }

        $value = $row['value'];

        if ($row['is_secret'] && is_string($value) && $value !== '') {
            try {
                $value = Crypt::decryptString($value);
            } catch (\Throwable) {
                return $default;
            }
        }

        if ($raw) {
            return $value;
        }

        return match ($row['type']) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer' => $value === null || $value === '' ? $default : (int) $value,
            'json' => $value === null ? $default : (json_decode((string) $value, true) ?? $default),
            default => $value ?? $default,
        };
    }

    /**
     * Persist a setting. Secrets are encrypted at rest; non-secret JSON is encoded.
     */
    public static function setValue(
        string $key,
        mixed $value,
        string $group = 'general',
        string $type = 'string',
        bool $secret = false,
        ?string $description = null,
        ?int $updatedBy = null,
    ): self {
        if ($secret) {
            $stored = ($value === null || $value === '') ? null : Crypt::encryptString((string) $value);
        } elseif ($type === 'json') {
            $stored = $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE);
        } elseif ($type === 'boolean') {
            $stored = $value ? '1' : '0';
        } else {
            $stored = $value === null ? null : (string) $value;
        }

        $setting = static::query()->updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value' => $stored,
                'type' => $type,
                'is_secret' => $secret,
                'description' => $description,
                'updated_by' => $updatedBy,
            ],
        );

        static::flushCache($key);

        return $setting;
    }
}
