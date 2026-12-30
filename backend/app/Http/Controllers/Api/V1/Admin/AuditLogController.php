<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()->with('user')->orderByDesc('id');

        if ($action = trim((string) $request->query('action', ''))) {
            $query->where('action', 'like', '%'.addcslashes($action, '%_\\').'%');
        }

        if ($userId = $request->query('user_id')) {
            $query->where('user_id', (int) $userId);
        }

        if ($from = (string) $request->query('from', '')) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
                $query->where('created_at', '>=', $from.' 00:00:00');
            }
        }

        if ($to = (string) $request->query('to', '')) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                $query->where('created_at', '<=', $to.' 23:59:59');
            }
        }

        $paginator = $query->paginate($this->perPage($request, 25))->withQueryString();

        return $this->paginated($paginator, AuditLogResource::class);
    }
}
