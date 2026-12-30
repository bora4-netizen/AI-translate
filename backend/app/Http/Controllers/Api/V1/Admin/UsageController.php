<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\UsageLogResource;
use App\Models\UsageLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UsageController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = UsageLog::query()->with('user');

        if ($feature = (string) $request->query('feature', '')) {
            $query->where('feature', $feature);
        }

        if ($status = (string) $request->query('status', '')) {
            $query->where('status', $status);
        }

        if ($provider = (string) $request->query('provider', '')) {
            $query->where('provider', $provider);
        }

        if ($billable = (string) $request->query('billable', '')) {
            if ($billable === 'yes') {
                $query->where('billable', true);
            } elseif ($billable === 'no') {
                $query->where('billable', false);
            }
        }

        if ($userId = $request->query('user_id')) {
            $query->where('user_id', (int) $userId);
        }

        if ($from = (string) $request->query('from', '')) {
            if ($this->isDate($from)) {
                $query->where('created_at', '>=', $from.' 00:00:00');
            }
        }

        if ($to = (string) $request->query('to', '')) {
            if ($this->isDate($to)) {
                $query->where('created_at', '<=', $to.' 23:59:59');
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('model', 'like', $like)
                    ->orWhere('provider', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhere('feature', 'like', $like);
            });
        }

        $summaryQuery = clone $query;
        $summary = [
            'total' => (clone $summaryQuery)->count(),
            'success' => (clone $summaryQuery)->where('status', 'success')->count(),
            'failed' => (clone $summaryQuery)->where('status', 'failed')->count(),
            'billable' => (clone $summaryQuery)->where('billable', true)->count(),
            'input_tokens' => (int) (clone $summaryQuery)->sum('input_tokens'),
            'output_tokens' => (int) (clone $summaryQuery)->sum('output_tokens'),
            'units' => (int) (clone $summaryQuery)->sum('units'),
            'cost_usd' => round((float) (clone $summaryQuery)->sum('cost_usd'), 6),
        ];

        $byFeature = (clone $query)
            ->selectRaw('feature, COUNT(*) as calls, COALESCE(SUM(cost_usd), 0) as cost, COALESCE(SUM(input_tokens), 0) as input_tokens, COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->groupBy('feature')
            ->orderByDesc('calls')
            ->get()
            ->map(fn ($row) => [
                'feature' => $row->feature,
                'calls' => (int) $row->calls,
                'cost_usd' => round((float) $row->cost, 6),
                'input_tokens' => (int) $row->input_tokens,
                'output_tokens' => (int) $row->output_tokens,
            ])->all();

        $paginator = $query->orderByDesc('id')->paginate($this->perPage($request, 25))->withQueryString();

        return $this->ok(
            collect($paginator->items())->map(fn (UsageLog $log) => (new UsageLogResource($log))->resolve())->all(),
            [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'summary' => $summary,
                'by_feature' => $byFeature,
            ],
        );
    }

    protected function isDate(string $value): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
    }
}
