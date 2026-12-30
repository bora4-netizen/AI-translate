<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\AuditLogResource;
use App\Models\AiConversation;
use App\Models\AuditLog;
use App\Models\DocumentTranslation;
use App\Models\Feedback;
use App\Models\ImageTranslation;
use App\Models\Translation;
use App\Models\UsageLog;
use App\Models\User;
use App\Models\VoiceRecord;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OverviewController extends ApiController
{
    public function __construct(protected SettingsService $settings) {}

    public function index(): JsonResponse
    {
        $today = Carbon::today();
        $weekAgo = $today->copy()->subDays(6);
        $monthAgo = $today->copy()->subDays(29);

        $users = [
            'total' => User::count(),
            'active' => User::where('is_active', true)->count(),
            'admins' => User::where('role', 'admin')->count(),
            'new_today' => User::where('created_at', '>=', $today)->count(),
            'new_7d' => User::where('created_at', '>=', $weekAgo)->count(),
        ];

        $content = [
            'translations' => Translation::count(),
            'translations_today' => Translation::where('created_at', '>=', $today)->count(),
            'translations_7d' => Translation::where('created_at', '>=', $weekAgo)->count(),
            'documents' => DocumentTranslation::count(),
            'documents_completed' => DocumentTranslation::where('status', 'completed')->count(),
            'documents_failed' => DocumentTranslation::where('status', 'failed')->count(),
            'documents_in_progress' => DocumentTranslation::whereIn('status', ['queued', 'processing'])->count(),
            'images' => ImageTranslation::count(),
            'voice_records' => VoiceRecord::count(),
            'conversations' => AiConversation::count(),
            'feedback_new' => Feedback::where('status', 'new')->count(),
        ];

        $usageBase = UsageLog::query();
        $usage = [
            'calls_today' => (clone $usageBase)->where('billable', true)->where('status', 'success')->where('created_at', '>=', $today)->count(),
            'calls_7d' => (clone $usageBase)->where('billable', true)->where('status', 'success')->where('created_at', '>=', $weekAgo)->count(),
            'calls_total' => (clone $usageBase)->where('billable', true)->where('status', 'success')->count(),
            'failed_24h' => (clone $usageBase)->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'cost_today' => round((float) (clone $usageBase)->where('created_at', '>=', $today)->sum('cost_usd'), 6),
            'cost_7d' => round((float) (clone $usageBase)->where('created_at', '>=', $weekAgo)->sum('cost_usd'), 6),
            'cost_30d' => round((float) (clone $usageBase)->where('created_at', '>=', $monthAgo)->sum('cost_usd'), 6),
            'cost_total' => round((float) (clone $usageBase)->sum('cost_usd'), 6),
            'tokens_30d' => (int) (clone $usageBase)->where('created_at', '>=', $monthAgo)->selectRaw('COALESCE(SUM(COALESCE(input_tokens,0) + COALESCE(output_tokens,0)), 0) as t')->value('t'),
        ];

        $featureToday = UsageLog::query()
            ->where('billable', true)
            ->where('status', 'success')
            ->where('created_at', '>=', $today)
            ->selectRaw('feature, COUNT(*) as calls, COALESCE(SUM(cost_usd), 0) as cost')
            ->groupBy('feature')
            ->orderByDesc('calls')
            ->get()
            ->map(fn ($r) => ['feature' => $r->feature, 'calls' => (int) $r->calls, 'cost_usd' => round((float) $r->cost, 6)])
            ->all();

        $feature30d = UsageLog::query()
            ->where('billable', true)
            ->where('status', 'success')
            ->where('created_at', '>=', $monthAgo)
            ->selectRaw('feature, COUNT(*) as calls, COALESCE(SUM(cost_usd), 0) as cost')
            ->groupBy('feature')
            ->orderByDesc('calls')
            ->get()
            ->map(fn ($r) => ['feature' => $r->feature, 'calls' => (int) $r->calls, 'cost_usd' => round((float) $r->cost, 6)])
            ->all();

        $dailyRows = UsageLog::query()
            ->where('created_at', '>=', $monthAgo)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as calls, SUM(CASE WHEN billable = 1 AND status = \'success\' THEN 1 ELSE 0 END) as billable, SUM(CASE WHEN status = \'failed\' THEN 1 ELSE 0 END) as failed, COALESCE(SUM(cost_usd), 0) as cost')
            ->groupByRaw('DATE(created_at)')
            ->get()
            ->keyBy('day');

        $daily = [];
        for ($i = 0; $i < 30; $i++) {
            $date = $monthAgo->copy()->addDays($i)->toDateString();
            $row = $dailyRows[$date] ?? null;
            $daily[] = [
                'date' => $date,
                'calls' => (int) ($row->calls ?? 0),
                'billable' => (int) ($row->billable ?? 0),
                'failed' => (int) ($row->failed ?? 0),
                'cost_usd' => round((float) ($row->cost ?? 0), 6),
            ];
        }

        $providerBreakdown = UsageLog::query()
            ->where('created_at', '>=', $monthAgo)
            ->whereNotNull('provider')
            ->selectRaw('provider, COUNT(*) as calls, COALESCE(SUM(cost_usd), 0) as cost, COALESCE(SUM(COALESCE(input_tokens,0)),0) as input_tokens, COALESCE(SUM(COALESCE(output_tokens,0)),0) as output_tokens')
            ->groupBy('provider')
            ->orderByDesc('calls')
            ->get()
            ->map(fn ($r) => [
                'provider' => $r->provider,
                'calls' => (int) $r->calls,
                'cost_usd' => round((float) $r->cost, 6),
                'input_tokens' => (int) $r->input_tokens,
                'output_tokens' => (int) $r->output_tokens,
            ])->all();

        $recentAudit = AuditLog::query()
            ->with('user')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(fn (AuditLog $log) => (new AuditLogResource($log))->resolve())
            ->all();

        return $this->ok([
            'users' => $users,
            'content' => $content,
            'usage' => $usage,
            'feature_usage_today' => $featureToday,
            'feature_usage_30d' => $feature30d,
            'daily_usage' => $daily,
            'provider_breakdown' => $providerBreakdown,
            'provider_status' => $this->settings->providerStatus(),
            'features' => $this->settings->features(),
            'capabilities' => $this->settings->capabilities(),
            'recent_audit' => $recentAudit,
        ]);
    }
}
