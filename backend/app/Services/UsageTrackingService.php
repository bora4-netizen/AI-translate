<?php

namespace App\Services;

use App\Exceptions\QuotaExceededException;
use App\Models\UsageLog;
use App\Models\User;
use Illuminate\Support\Carbon;

class UsageTrackingService
{
    /** Quota keys that can be enforced, in display order. */
    public const QUOTA_FEATURES = [
        'text_translation',
        'image_translation',
        'voice_translation',
        'text_to_speech',
        'document_translation',
        'assistant',
    ];

    public function __construct(protected SettingsService $settings) {}

    /**
     * Throw when the caller has exhausted today's allowance for a feature.
     */
    public function ensureQuota(string $feature, ?User $user, ?string $ip): void
    {
        $plan = $user ? 'user' : 'guest';
        $limit = $this->settings->dailyLimit($user, $feature);

        if ($limit <= 0) {
            throw new QuotaExceededException($feature, 0, $plan, $this->resetAt());
        }

        if ($this->usedToday($feature, $user, $ip) >= $limit) {
            throw new QuotaExceededException($feature, $limit, $plan, $this->resetAt());
        }
    }

    public function usedToday(string $feature, ?User $user, ?string $ip): int
    {
        $query = UsageLog::query()
            ->where('feature', $feature)
            ->where('billable', true)
            ->where('status', 'success')
            ->where('created_at', '>=', Carbon::today());

        if ($user) {
            $query->where('user_id', $user->id);
        } else {
            $query->whereNull('user_id')->where('ip_address', $ip);
        }

        return $query->count();
    }

    /**
     * Usage overview for the authenticated user (dashboard) or a guest (IP).
     *
     * @return array<string, array{used: int, limit: int, remaining: int}>
     */
    public function quotaSummary(?User $user, ?string $ip): array
    {
        $plan = $user ? 'user' : 'guest';
        $features = (array) config("linguaai.defaults.quotas.{$plan}", []);
        $out = [];

        foreach ($features as $feature => $default) {
            $limit = $this->settings->dailyLimit($user, $feature);
            $used = $this->usedToday($feature, $user, $ip);
            $out[$feature] = [
                'used' => $used,
                'limit' => $limit,
                'remaining' => max(0, $limit - $used),
            ];
        }

        return $out;
    }

    public function usedAnyToday(?User $user, ?string $ip): int
    {
        $query = UsageLog::query()
            ->where('billable', true)
            ->where('status', 'success')
            ->where('created_at', '>=', Carbon::today());

        if ($user) {
            $query->where('user_id', $user->id);
        } else {
            $query->whereNull('user_id')->where('ip_address', $ip);
        }

        return $query->count();
    }

    public function resetAt(): Carbon
    {
        return Carbon::tomorrow();
    }

    /**
     * Persist a usage log row. Never throws into the caller path.
     */
    public function record(array $attributes): ?UsageLog
    {
        try {
            return UsageLog::create(array_merge([
                'status' => 'success',
                'billable' => false,
                'units' => 0,
                'cost_usd' => 0,
                'duration_ms' => 0,
                'created_at' => now(),
            ], $attributes));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
