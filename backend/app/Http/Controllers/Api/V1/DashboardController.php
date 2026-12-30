<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\DocumentTranslationResource;
use App\Http\Resources\ImageTranslationResource;
use App\Http\Resources\TranslationResource;
use App\Models\AiConversation;
use App\Models\DocumentTranslation;
use App\Models\Favorite;
use App\Models\ImageTranslation;
use App\Models\Translation;
use App\Models\UsageLog;
use App\Models\VoiceSession;
use App\Services\UsageTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends ApiController
{
    public function __construct(protected UsageTrackingService $usage) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->authUser($request);
        $days = 14;
        $start = Carbon::today()->subDays($days - 1);

        $totals = [
            'translations' => Translation::where('user_id', $user->id)->count(),
            'favorites' => Favorite::where('user_id', $user->id)->count(),
            'documents' => DocumentTranslation::where('user_id', $user->id)->count(),
            'images' => ImageTranslation::where('user_id', $user->id)->count(),
            'voice_sessions' => VoiceSession::where('user_id', $user->id)->count(),
            'conversations' => AiConversation::where('user_id', $user->id)->count(),
            'words_translated' => (int) Translation::where('user_id', $user->id)->sum('word_count'),
            'characters_translated' => (int) Translation::where('user_id', $user->id)->sum('character_count'),
        ];

        $usageRows = UsageLog::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as day, feature, COUNT(*) as calls, COALESCE(SUM(cost_usd), 0) as cost')
            ->groupByRaw('DATE(created_at), feature')
            ->get();

        $daily = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i)->toDateString();
            $daily[$date] = ['date' => $date, 'calls' => 0, 'cost' => 0.0, 'by_feature' => []];
        }

        foreach ($usageRows as $row) {
            $day = (string) $row->day;

            if (! isset($daily[$day])) {
                continue;
            }

            $daily[$day]['calls'] += (int) $row->calls;
            $daily[$day]['cost'] += (float) $row->cost;
            $daily[$day]['by_feature'][$row->feature] = (int) $row->calls;
        }

        $billableToday = UsageLog::query()
            ->where('user_id', $user->id)
            ->where('billable', true)
            ->where('status', 'success')
            ->where('created_at', '>=', Carbon::today())
            ->count();

        $usageByFeature = UsageLog::query()
            ->where('user_id', $user->id)
            ->where('feature', '!=', '')
            ->where('billable', true)
            ->where('status', 'success')
            ->where('created_at', '>=', Carbon::today()->subDays(29))
            ->selectRaw('feature, COUNT(*) as calls, COALESCE(SUM(cost_usd), 0) as cost, COALESCE(SUM(units), 0) as units')
            ->groupBy('feature')
            ->orderByDesc('calls')
            ->get()
            ->map(fn ($row) => [
                'feature' => $row->feature,
                'calls' => (int) $row->calls,
                'cost_usd' => round((float) $row->cost, 6),
                'units' => (int) $row->units,
            ])->all();

        $recentTranslations = Translation::query()
            ->where('user_id', $user->id)
            ->with('favorites')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Translation $t) => (new TranslationResource($t))->resolve())
            ->all();

        $recentDocuments = DocumentTranslation::query()
            ->where('user_id', $user->id)
            ->with('document')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (DocumentTranslation $t) => (new DocumentTranslationResource($t))->resolve())
            ->all();

        $recentImages = ImageTranslation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(4)
            ->get()
            ->map(fn (ImageTranslation $t) => (new ImageTranslationResource($t))->resolve())
            ->all();

        return $this->ok([
            'totals' => $totals,
            'quota' => $this->usage->quotaSummary($user, $request->ip()),
            'quota_resets_at' => $this->usage->resetAt()->toIso8601String(),
            'billable_calls_today' => $billableToday,
            'daily_usage' => array_values($daily),
            'usage_by_feature' => $usageByFeature,
            'recent_translations' => $recentTranslations,
            'recent_documents' => $recentDocuments,
            'recent_images' => $recentImages,
        ]);
    }
}
